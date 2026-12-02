<?php

namespace App\Jobs;

use App\Http\Controllers\ChainRecordController;
use App\Models\ChainRecord;
use App\Models\Payment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RecordPaymentOnChain implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $paymentId) {}

    public function handle(): void
    {
        $payment = Payment::with('chainRecord')->findOrFail($this->paymentId);

        if ($payment->status !== 'success') {
            Log::info('RecordPaymentOnChain: pembayaran bukan success, dilewati.', ['payment_id' => $this->paymentId]);
            return;
        }

        $signerUrl    = config('services.ethereum.signer_url');
        $contractAddr = config('services.ethereum.contract_address');
        $signerToken  = config('services.ethereum.signer_token');

        if (!$signerUrl || !$contractAddr || !$signerToken) {
            Log::warning('Blockchain config tidak lengkap, pencatatan dilewati.', ['payment_id' => $this->paymentId]);
            $record = $payment->chainRecord ?? ChainRecord::create([
                'payment_id'   => $payment->id,
                'payment_ref'  => '0x' . bin2hex(random_bytes(32)),
                'payload_hash' => '',
                'chain_status' => 'failed',
            ]);
            $record->update([
                'chain_status'  => 'failed',
                'error_message' => 'Konfigurasi blockchain tidak lengkap.',
            ]);
            return;
        }

        $record = $payment->chainRecord ?? ChainRecord::create([
            'payment_id'   => $payment->id,
            'payment_ref'  => '0x' . bin2hex(random_bytes(32)),
            'payload_hash' => '',
            'chain_status' => 'pending',
        ]);
        $payment->setRelation('chainRecord', $record);

        if ($record->chain_status === 'recorded') {
            Log::info('RecordPaymentOnChain: sudah tercatat, dilewati.', ['payment_id' => $this->paymentId]);
            return;
        }

        $hash = ChainRecordController::computeHash($payment);
        $record->update([
            'payload_hash'  => $hash,
            'chain_status'  => 'pending',
            'error_message' => null,
        ]);

        try {
            $checkResponse = Http::withToken($signerToken)->timeout(10)->get($signerUrl . '/is-recorded', [
                'payment_ref' => $record->payment_ref,
            ]);

            if ($checkResponse->successful() && $checkResponse->json('is_recorded') === true) {
                $verifyResponse = Http::withToken($signerToken)->timeout(10)->get($signerUrl . '/verify', [
                    'payment_ref' => $record->payment_ref,
                ]);
                $onchainHash = $verifyResponse->json('payload_hash');

                if (!$verifyResponse->successful()
                    || !is_string($onchainHash)
                    || !preg_match('/^0x[a-fA-F0-9]{64}$/', $onchainHash)
                    || !hash_equals(strtolower($hash), strtolower($onchainHash))) {
                    $record->update([
                        'chain_status' => 'failed',
                        'error_message' => 'Hash on-chain tidak cocok dengan payload pembayaran.',
                    ]);
                    Log::error('RecordPaymentOnChain: hash on-chain berbeda dari payload lokal.', [
                        'payment_id' => $this->paymentId,
                    ]);
                    return;
                }

                $txHash = $checkResponse->json('tx_hash');
                $record->update([
                    'chain_status'     => 'recorded',
                    'tx_hash'          => $txHash,
                    'contract_address' => $contractAddr,
                    'recorded_at'      => now(),
                    'error_message'    => null,
                ]);
                Log::info('RecordPaymentOnChain: paymentRef sudah tercatat on-chain, status disinkronkan.', [
                    'payment_id'  => $this->paymentId,
                    'payment_ref' => $record->payment_ref,
                ]);
                return;
            }
        } catch (\Throwable $e) {
            Log::warning('RecordPaymentOnChain: gagal cek isRecorded, lanjut kirim.', [
                'payment_id' => $this->paymentId,
                'error'      => $e->getMessage(),
            ]);
        }

        try {
            $response = Http::withToken($signerToken)->timeout(60)->post($signerUrl . '/record', [
                'payment_ref'  => $record->payment_ref,
                'payload_hash' => $hash,
            ]);

            if ($response->successful()) {
                $txHash = $response->json('tx_hash');
                if (!is_string($txHash) || !preg_match('/^0x[a-fA-F0-9]{64}$/', $txHash)) {
                    throw new \RuntimeException('Signer tidak mengembalikan transaction hash yang valid.');
                }

                $record->update([
                    'tx_hash'          => $txHash,
                    'contract_address' => $contractAddr,
                    'chain_status'     => 'recorded',
                    'recorded_at'      => now(),
                    'retry_count'      => $record->retry_count + 1,
                    'error_message'    => null,
                ]);
                Log::info('RecordPaymentOnChain: berhasil dicatat on-chain.', [
                    'payment_id' => $this->paymentId,
                    'tx_hash'    => $txHash,
                ]);
            } else {
                throw new \Exception('Sidecar error: ' . $response->body());
            }
        } catch (\Throwable $e) {
            Log::error('RecordPaymentOnChain: gagal.', [
                'payment_id' => $this->paymentId,
                'error'      => $e->getMessage(),
            ]);
            $record->update([
                'chain_status'  => 'failed',
                'error_message' => self::friendlyError($e),
                'retry_count'   => $record->retry_count + 1,
            ]);

            throw $e;
        }
    }

    private static function friendlyError(\Throwable $e): string
    {
        $msg = $e->getMessage();

        if ($e instanceof \Illuminate\Http\Client\ConnectionException
            || str_contains($msg, 'cURL error')
            || str_contains($msg, 'Connection refused')
            || str_contains($msg, 'Could not resolve host')) {
            return 'Layanan pencatatan blockchain sedang tidak terjangkau. Silakan coba lagi beberapa saat.';
        }

        if (str_contains($msg, '429') || stripos($msg, 'rate limit') !== false || stripos($msg, 'too many request') !== false) {
            return 'Jaringan blockchain sedang sibuk. Silakan coba catat ulang.';
        }

        if (stripos($msg, 'insufficient funds') !== false || stripos($msg, 'gas required exceeds') !== false) {
            return 'Saldo gas fee tidak mencukupi untuk transaksi blockchain.';
        }

        if (stripos($msg, 'nonce') !== false || stripos($msg, 'replacement') !== false) {
            return 'Konflik transaksi blockchain. Silakan coba catat ulang.';
        }

        if (stripos($msg, 'konfigurasi') !== false || stripos($msg, 'config') !== false) {
            return 'Konfigurasi blockchain belum lengkap.';
        }

        if (stripos($msg, 'transaction hash') !== false) {
            return 'Respons layanan pencatatan tidak valid. Silakan coba catat ulang.';
        }

        return 'Pencatatan ke blockchain gagal diproses. Silakan coba lagi.';
    }
}
