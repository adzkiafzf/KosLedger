<?php

namespace Tests\Feature;

use App\Http\Controllers\ChainRecordController;
use App\Jobs\RecordPaymentOnChain;
use App\Models\Bill;
use App\Models\ChainRecord;
use App\Models\Occupancy;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ChainRecordTest extends TestCase
{
    use RefreshDatabase;

    private User $anggota;
    private Payment $payment;
    private string $paymentRef;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ethereum.signer_url' => 'http://signer.test',
            'services.ethereum.contract_address' => '0x' . str_repeat('b', 40),
            'services.ethereum.signer_token' => 'test-signer-token',
        ]);
        $this->paymentRef = '0x' . str_repeat('a', 64);

        $this->anggota = User::create([
            'name' => 'Penghuni Test',
            'username' => 'anggota_chain_test',
            'password' => bcrypt('password'),
            'role' => 'anggota',
            'is_active' => true,
        ]);

        $room = Room::create([
            'room_number' => '201',
            'monthly_rate' => 500000,
            'capacity' => 1,
            'status' => 'occupied',
        ]);

        $occupancy = Occupancy::create([
            'user_id' => $this->anggota->id,
            'room_id' => $room->id,
            'start_date' => now()->subMonth(),
            'status' => 'active',
        ]);

        $bill = Bill::create([
            'occupancy_id' => $occupancy->id,
            'period' => now()->format('Y-m'),
            'due_date' => now()->addDays(7),
            'total_amount' => 500000,
            'status' => 'paid',
            'created_by' => $this->anggota->id,
        ]);

        $this->payment = Payment::create([
            'bill_id' => $bill->id,
            'method' => 'gateway',
            'amount' => 500000,
            'status' => 'success',
            'paid_at' => now(),
        ]);

        $this->createChainRecord();
    }

    public function test_verifikasi_membandingkan_hash_lokal_dan_on_chain(): void
    {
        $hash = ChainRecordController::computeHash($this->payment);
        Http::fake([
            'http://signer.test/verify*' => Http::response([
                'is_recorded' => true,
                'payload_hash' => $hash,
                'tx_hash' => '0x' . str_repeat('c', 64),
            ]),
        ]);

        $response = $this->actingAs($this->anggota, 'sanctum')
            ->postJson("/api/chain-records/{$this->payment->id}/verify");

        $response->assertOk()
            ->assertJsonPath('data.match', true)
            ->assertJsonPath('data.local_match', true)
            ->assertJsonPath('data.chain_match', true)
            ->assertJsonPath('data.onchain_hash', $hash);

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'http://signer.test/verify')
            && $request['payment_ref'] === $this->paymentRef);
    }

    public function test_verifikasi_gagal_jika_hash_on_chain_berbeda(): void
    {
        Http::fake([
            'http://signer.test/verify*' => Http::response([
                'is_recorded' => true,
                'payload_hash' => '0x' . str_repeat('d', 64),
                'tx_hash' => '0x' . str_repeat('c', 64),
            ]),
        ]);

        $response = $this->actingAs($this->anggota, 'sanctum')
            ->postJson("/api/chain-records/{$this->payment->id}/verify");

        $response->assertOk()
            ->assertJsonPath('data.match', false)
            ->assertJsonPath('data.local_match', true)
            ->assertJsonPath('data.chain_match', false);
    }

    public function test_anggota_tidak_dapat_memverifikasi_pembayaran_milik_orang_lain(): void
    {
        $otherUser = User::create([
            'name' => 'Anggota Lain',
            'username' => 'anggota_chain_other',
            'password' => bcrypt('password'),
            'role' => 'anggota',
            'is_active' => true,
        ]);

        $this->actingAs($otherUser, 'sanctum')
            ->postJson("/api/chain-records/{$this->payment->id}/verify")
            ->assertForbidden();
    }

    public function test_job_mencatat_hash_payload_yang_sama_dengan_verifikasi(): void
    {
        $this->payment->chainRecord->delete();
        $this->payment->load('chainRecord');

        Http::fake([
            'http://signer.test/is-recorded*' => Http::response(['is_recorded' => false]),
            'http://signer.test/record' => Http::response([
                'tx_hash' => '0x' . str_repeat('e', 64),
            ]),
        ]);

        (new RecordPaymentOnChain($this->payment->id))->handle();

        $record = ChainRecord::where('payment_id', $this->payment->id)->firstOrFail();
        $this->payment->refresh();
        $this->payment->setRelation('chainRecord', $record);

        $this->assertSame(ChainRecordController::computeHash($this->payment), $record->payload_hash);
        $this->assertSame('recorded', $record->chain_status);
    }

    public function test_pembayaran_manual_sukses_mengantrekan_pencatatan_hash(): void
    {
        $bendahara = User::create([
            'name' => 'Bendahara Test',
            'username' => 'bendahara_chain_test',
            'password' => bcrypt('password'),
            'role' => 'bendahara',
            'is_active' => true,
        ]);
        $this->payment->bill->update(['status' => 'unpaid']);
        $this->payment->update(['status' => 'failed']);
        Queue::fake();

        $response = $this->actingAs($bendahara, 'sanctum')
            ->postJson("/api/bills/{$this->payment->bill_id}/manual-payment", [
                'amount' => 500000,
                'paid_at' => now()->toIso8601String(),
            ]);

        $response->assertCreated();
        Queue::assertPushed(RecordPaymentOnChain::class);
    }

    public function test_retry_mengubah_status_menjadi_pending_dan_menghapus_error_lama(): void
    {
        $bendahara = User::create([
            'name' => 'Bendahara Retry Test',
            'username' => 'bendahara_retry_test',
            'password' => bcrypt('password'),
            'role' => 'bendahara',
            'is_active' => true,
        ]);
        $record = $this->payment->chainRecord;
        $record->update([
            'chain_status' => 'failed',
            'error_message' => 'Error teknis lama',
        ]);
        Queue::fake();

        $this->actingAs($bendahara, 'sanctum')
            ->postJson("/api/chain-records/{$this->payment->id}/retry")
            ->assertOk();

        $record->refresh();
        $this->assertSame('pending', $record->chain_status);
        $this->assertNull($record->error_message);
        Queue::assertPushed(RecordPaymentOnChain::class);
    }

    public function test_error_rpc_disimpan_sebagai_pesan_ramah_dan_bukan_detail_teknis(): void
    {
        $this->payment->chainRecord->update(['chain_status' => 'failed']);
        Http::fake([
            'http://signer.test/is-recorded*' => Http::response(['is_recorded' => false]),
            'http://signer.test/record' => Http::response(
                ['error' => 'could not coalesce error: provider response'],
                500
            ),
        ]);

        try {
            (new RecordPaymentOnChain($this->payment->id))->handle();
            $this->fail('Job seharusnya melempar error setelah gagal mencatat.');
        } catch (\Exception $exception) {
            $this->assertStringContainsString('Sidecar error', $exception->getMessage());
        }

        $record = $this->payment->chainRecord->fresh();
        $this->assertSame('failed', $record->chain_status);
        $this->assertSame(
            'Jaringan blockchain sedang sibuk. Silakan coba catat ulang.',
            $record->error_message
        );
        $this->assertStringNotContainsString('coalesce', $record->error_message);
    }

    private function createChainRecord(): ChainRecord
    {
        $record = ChainRecord::create([
            'payment_id' => $this->payment->id,
            'payment_ref' => $this->paymentRef,
            'payload_hash' => '0x' . str_repeat('0', 64),
            'chain_status' => 'recorded',
        ]);

        $this->payment->setRelation('chainRecord', $record);
        $record->update(['payload_hash' => ChainRecordController::computeHash($this->payment)]);

        return $record;
    }
}
