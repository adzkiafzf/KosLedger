<?php

namespace App\Http\Controllers;

use App\Models\ChainRecord;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChainRecordController extends Controller
{
    public function index(Request $request)
    {
        $records = ChainRecord::with('payment:id,bill_id,status,amount')->latest()->paginate(20);

        return response()->json(['data' => $records]);
    }

    public function show(Request $request, Payment $payment)
    {
        $user = $request->user();

        if ($user->role === 'anggota') {
            $ownerId = $payment->bill->occupancy->user_id ?? null;
            abort_if($ownerId !== $user->id, 403, 'Akses ditolak.');
        }

        $record = $payment->chainRecord;
        abort_if(!$record, 404, 'Catatan blockchain tidak ditemukan.');

        return response()->json(['data' => $record]);
    }

    public function verify(Request $request, Payment $payment)
    {
        $this->authorizeAccess($request, $payment);

        $record = $payment->chainRecord;
        abort_if(!$record, 404, 'Catatan blockchain tidak ditemukan.');
        abort_if($payment->status !== 'success', 409, 'Hanya pembayaran sukses yang dapat diverifikasi.');

        $recomputedHash = $this->computeHash($payment);
        $localMatch = hash_equals(strtolower($record->payload_hash), strtolower($recomputedHash));
        $signerUrl = config('services.ethereum.signer_url');
        $signerToken = config('services.ethereum.signer_token');

        if (!$signerUrl || !$signerToken || !config('services.ethereum.contract_address')) {
            return response()->json(['message' => 'Konfigurasi blockchain belum lengkap.'], 503);
        }

        try {
            $chainResponse = Http::withToken($signerToken)->timeout(10)->get($signerUrl . '/verify', [
                'payment_ref' => $record->payment_ref,
            ]);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::warning('Verifikasi blockchain gagal terhubung ke signer.', [
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Layanan verifikasi blockchain tidak dapat dihubungi.'], 503);
        }

        if (!$chainResponse->successful()) {
            Log::warning('Signer menolak permintaan verifikasi blockchain.', [
                'payment_id' => $payment->id,
                'status' => $chainResponse->status(),
            ]);

            return response()->json(['message' => 'Layanan verifikasi blockchain gagal memproses permintaan.'], 503);
        }

        $chainData = $chainResponse->json();
        if (!is_array($chainData)
            || !array_key_exists('is_recorded', $chainData)
            || !is_bool($chainData['is_recorded'])) {
            Log::warning('Respons signer untuk verifikasi blockchain tidak valid.', [
                'payment_id' => $payment->id,
            ]);

            return response()->json(['message' => 'Respons layanan verifikasi blockchain tidak valid.'], 502);
        }

        $chainRecorded = $chainData['is_recorded'] === true;
        $onchainHash = $chainData['payload_hash'] ?? null;
        if ($chainRecorded && (!is_string($onchainHash) || !preg_match('/^0x[a-fA-F0-9]{64}$/', $onchainHash))) {
            Log::warning('Signer tidak mengembalikan hash on-chain yang valid.', [
                'payment_id' => $payment->id,
            ]);

            return response()->json(['message' => 'Data hash on-chain dari layanan verifikasi tidak valid.'], 502);
        }

        $chainMatch = $chainRecorded
            && hash_equals(strtolower($recomputedHash), strtolower($onchainHash));
        $match = $localMatch && $chainMatch;

        return response()->json([
            'data' => [
                'match'           => $match,
                'local_match'     => $localMatch,
                'chain_match'     => $chainMatch,
                'chain_recorded'  => $chainRecorded,
                'stored_hash'     => $record->payload_hash,
                'recomputed_hash' => $recomputedHash,
                'onchain_hash'    => $onchainHash,
                'tx_hash'         => $chainData['tx_hash'] ?? null,
                'chain_status'    => $record->chain_status,
            ],
            'message' => !$chainRecorded
                ? 'Catatan pembayaran belum ditemukan di blockchain.'
                : ($match
                    ? 'Hash lokal dan hash on-chain cocok. Data konsisten.'
                    : 'Verifikasi hash gagal. Data lokal dan/atau catatan on-chain tidak cocok.'),
        ]);
    }

    public function retry(Payment $payment)
    {
        abort_if($payment->status !== 'success', 422, 'Hanya pembayaran sukses yang dapat dicatat ulang.');

        $record = $payment->chainRecord;

        // Jika belum ada chain record sama sekali, buat baru
        if (!$record) {
            $record = ChainRecord::create([
                'payment_id'   => $payment->id,
                'payment_ref'  => '0x' . bin2hex(random_bytes(32)),
                'payload_hash' => '',
                'chain_status' => 'pending',
            ]);
        } elseif ($record->chain_status === 'recorded') {
            abort(409, 'Sudah tercatat di blockchain.');
        } else {
            $record->update([
                'chain_status'  => 'pending',
                'error_message' => null,
            ]);
        }

        dispatch(new \App\Jobs\RecordPaymentOnChain($payment->id));

        return response()->json(['message' => 'Pencatatan blockchain dijadwalkan.', 'data' => $record->fresh()]);
    }

    public static function computeHash(Payment $payment): string
    {
        $record = $payment->chainRecord;
        if (!$record) {
            throw new \LogicException('Catatan blockchain diperlukan untuk membentuk payload hash.');
        }

        $payload = json_encode([
            'schema_version' => '1',
            'payment_ref'    => $record->payment_ref,
            'amount'         => $payment->amount,
            'status'         => $payment->status,
            'verified_at'    => $payment->paid_at?->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return '0x' . hash('sha256', $payload);
    }

    private function authorizeAccess(Request $request, Payment $payment): void
    {
        if ($request->user()->role === 'anggota') {
            $ownerId = $payment->bill->occupancy->user_id ?? null;
            abort_if($ownerId !== $request->user()->id, 403, 'Akses ditolak.');
        }
    }
}
