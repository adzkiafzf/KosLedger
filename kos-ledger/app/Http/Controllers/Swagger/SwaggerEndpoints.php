<?php

namespace App\Http\Controllers\Swagger;

use OpenApi\Attributes as OA;

// =========================================================================
// BILLS
// =========================================================================

#[OA\Get(
    path: '/bills',
    summary: 'Daftar tagihan (Bendahara & Anggota)',
    security: [['sanctum' => []]],
    tags: ['Bills'],
    parameters: [
        new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['paid', 'unpaid'])),
        new OA\Parameter(name: 'period', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: '2025-01')),
    ],
    responses: [new OA\Response(response: 200, description: 'Paginated list tagihan')]
)]
#[OA\Post(
    path: '/bills',
    summary: 'Buat tagihan baru (Bendahara)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['occupancy_id', 'period', 'due_date', 'items'],
            properties: [
                new OA\Property(property: 'occupancy_id', type: 'integer', example: 1),
                new OA\Property(property: 'period', type: 'string', example: '2025-01'),
                new OA\Property(property: 'due_date', type: 'string', format: 'date', example: '2025-01-10'),
                new OA\Property(
                    property: 'items',
                    type: 'array',
                    items: new OA\Items(properties: [
                        new OA\Property(property: 'category', type: 'string', example: 'sewa'),
                        new OA\Property(property: 'description', type: 'string', example: 'Sewa kamar Januari 2025'),
                        new OA\Property(property: 'amount', type: 'integer', example: 800000),
                    ])
                ),
            ]
        )
    ),
    tags: ['Bills'],
    responses: [
        new OA\Response(response: 201, description: 'Tagihan berhasil dibuat'),
        new OA\Response(response: 409, description: 'Tagihan periode ini sudah ada'),
    ]
)]
#[OA\Get(
    path: '/bills/{id}',
    summary: 'Detail tagihan',
    security: [['sanctum' => []]],
    tags: ['Bills'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(response: 200, description: 'Data tagihan beserta items & payments'),
        new OA\Response(response: 403, description: 'Akses ditolak'),
        new OA\Response(response: 404, description: 'Tidak ditemukan'),
    ]
)]
#[OA\Put(
    path: '/bills/{id}',
    summary: 'Update tagihan (Bendahara)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'due_date', type: 'string', format: 'date'),
            new OA\Property(property: 'period', type: 'string', example: '2025-02'),
        ])
    ),
    tags: ['Bills'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(response: 200, description: 'Tagihan diperbarui'),
        new OA\Response(response: 409, description: 'Tagihan sudah lunas, tidak bisa diubah'),
    ]
)]
#[OA\Get(
    path: '/bills/{id}/items',
    summary: 'Komponen item tagihan',
    security: [['sanctum' => []]],
    tags: ['Bills'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [new OA\Response(response: 200, description: 'List item tagihan')]
)]
#[OA\Post(
    path: '/bills/{id}/manual-payment',
    summary: 'Catat pembayaran manual (Bendahara)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['amount', 'paid_at'],
            properties: [
                new OA\Property(property: 'amount', type: 'integer', example: 800000),
                new OA\Property(property: 'paid_at', type: 'string', format: 'date', example: '2025-01-05'),
                new OA\Property(property: 'note', type: 'string', example: 'Diterima tunai di kantor'),
            ]
        )
    ),
    tags: ['Bills'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(response: 201, description: 'Pembayaran manual berhasil dicatat'),
        new OA\Response(response: 409, description: 'Tagihan sudah lunas'),
    ]
)]
#[OA\Post(
    path: '/bills/{id}/checkout',
    summary: 'Checkout pembayaran via Midtrans (Anggota)',
    security: [['sanctum' => []]],
    tags: ['Bills'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(
            response: 201,
            description: 'Snap token berhasil dibuat',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'payment_id', type: 'integer'),
                    new OA\Property(property: 'order_id', type: 'string', example: 'KL-1-ABCD1234'),
                    new OA\Property(property: 'snap_token', type: 'string'),
                ]),
            ])
        ),
        new OA\Response(response: 409, description: 'Tagihan sudah lunas atau ada transaksi pending'),
    ]
)]

// =========================================================================
// PAYMENTS
// =========================================================================

#[OA\Get(
    path: '/payments',
    summary: 'Daftar pembayaran (Bendahara & Anggota)',
    security: [['sanctum' => []]],
    tags: ['Payments'],
    parameters: [
        new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'success', 'failed', 'expired'])),
    ],
    responses: [new OA\Response(response: 200, description: 'Paginated list pembayaran')]
)]
#[OA\Get(
    path: '/payments/{id}',
    summary: 'Detail pembayaran',
    security: [['sanctum' => []]],
    tags: ['Payments'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(response: 200, description: 'Data pembayaran beserta chain record'),
        new OA\Response(response: 403, description: 'Akses ditolak'),
    ]
)]
#[OA\Post(
    path: '/payments/{id}/expire',
    summary: 'Expire transaksi pending (Anggota)',
    security: [['sanctum' => []]],
    tags: ['Payments'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(response: 200, description: 'Transaksi di-expire'),
        new OA\Response(response: 409, description: 'Hanya transaksi pending yang bisa di-expire'),
    ]
)]

// =========================================================================
// TRANSACTIONS (KAS)
// =========================================================================

#[OA\Get(
    path: '/transactions',
    summary: 'Daftar transaksi kas (Bendahara)',
    security: [['sanctum' => []]],
    tags: ['Transactions'],
    responses: [new OA\Response(response: 200, description: 'Paginated list transaksi kas')]
)]
#[OA\Post(
    path: '/transactions',
    summary: 'Catat transaksi kas baru (Bendahara)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['type', 'category', 'description', 'amount', 'trx_date'],
            properties: [
                new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense']),
                new OA\Property(property: 'category', type: 'string', example: 'utilitas'),
                new OA\Property(property: 'description', type: 'string', example: 'Bayar listrik Januari'),
                new OA\Property(property: 'amount', type: 'integer', example: 350000),
                new OA\Property(property: 'trx_date', type: 'string', format: 'date', example: '2025-01-05'),
            ]
        )
    ),
    tags: ['Transactions'],
    responses: [new OA\Response(response: 201, description: 'Transaksi berhasil dicatat')]
)]
#[OA\Get(
    path: '/transactions/{id}',
    summary: 'Detail transaksi kas',
    security: [['sanctum' => []]],
    tags: ['Transactions'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [new OA\Response(response: 200, description: 'Data transaksi')]
)]
#[OA\Put(
    path: '/transactions/{id}',
    summary: 'Update transaksi kas (Bendahara)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'description', type: 'string'),
            new OA\Property(property: 'amount', type: 'integer'),
            new OA\Property(property: 'trx_date', type: 'string', format: 'date'),
        ])
    ),
    tags: ['Transactions'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [new OA\Response(response: 200, description: 'Transaksi diperbarui')]
)]

// =========================================================================
// REPORTS
// =========================================================================

#[OA\Get(
    path: '/reports/finance',
    summary: 'Laporan keuangan (Bendahara & Pemilik)',
    security: [['sanctum' => []]],
    tags: ['Reports'],
    parameters: [
        new OA\Parameter(name: 'start_date', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
        new OA\Parameter(name: 'end_date', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Ringkasan keuangan & list transaksi',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'total_income', type: 'integer'),
                    new OA\Property(property: 'total_expense', type: 'integer'),
                    new OA\Property(property: 'balance', type: 'integer'),
                    new OA\Property(property: 'transactions', type: 'object'),
                ]),
            ])
        ),
    ]
)]
#[OA\Get(
    path: '/reports/payments',
    summary: 'Laporan pembayaran (Bendahara & Pemilik)',
    security: [['sanctum' => []]],
    tags: ['Reports'],
    parameters: [
        new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'start_date', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
        new OA\Parameter(name: 'end_date', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Summary & list pembayaran',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'summary', type: 'object', properties: [
                        new OA\Property(property: 'total_success', type: 'integer'),
                        new OA\Property(property: 'count_success', type: 'integer'),
                        new OA\Property(property: 'count_pending', type: 'integer'),
                        new OA\Property(property: 'count_failed', type: 'integer'),
                    ]),
                ]),
            ])
        ),
    ]
)]
#[OA\Get(
    path: '/reports/occupancy',
    summary: 'Laporan hunian (Admin & Pemilik)',
    security: [['sanctum' => []]],
    tags: ['Reports'],
    parameters: [
        new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['active', 'ended'])),
    ],
    responses: [new OA\Response(response: 200, description: 'Paginated list hunian')]
)]

// =========================================================================
// CHAIN RECORDS
// =========================================================================

#[OA\Get(
    path: '/chain-records',
    summary: 'Daftar catatan blockchain (Bendahara & Pemilik)',
    security: [['sanctum' => []]],
    tags: ['ChainRecords'],
    responses: [new OA\Response(response: 200, description: 'Paginated list chain records')]
)]
#[OA\Get(
    path: '/chain-records/{paymentId}',
    summary: 'Detail chain record berdasarkan payment ID',
    security: [['sanctum' => []]],
    tags: ['ChainRecords'],
    parameters: [new OA\Parameter(name: 'paymentId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Data chain record',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'payment_ref', type: 'string'),
                    new OA\Property(property: 'payload_hash', type: 'string'),
                    new OA\Property(property: 'tx_hash', type: 'string', nullable: true),
                    new OA\Property(property: 'chain_status', type: 'string', enum: ['pending', 'recorded', 'failed']),
                    new OA\Property(property: 'recorded_at', type: 'string', format: 'date-time', nullable: true),
                ]),
            ])
        ),
        new OA\Response(response: 404, description: 'Chain record tidak ditemukan'),
    ]
)]
#[OA\Post(
    path: '/chain-records/{paymentId}/verify',
    summary: 'Verifikasi integritas hash blockchain',
    security: [['sanctum' => []]],
    tags: ['ChainRecords'],
    parameters: [new OA\Parameter(name: 'paymentId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Hasil verifikasi hash',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'match', type: 'boolean'),
                    new OA\Property(property: 'stored_hash', type: 'string'),
                    new OA\Property(property: 'recomputed_hash', type: 'string'),
                    new OA\Property(property: 'chain_status', type: 'string'),
                ]),
                new OA\Property(property: 'message', type: 'string'),
            ])
        ),
    ]
)]
#[OA\Post(
    path: '/chain-records/{paymentId}/retry',
    summary: 'Jadwalkan ulang pencatatan blockchain (Bendahara)',
    security: [['sanctum' => []]],
    tags: ['ChainRecords'],
    parameters: [new OA\Parameter(name: 'paymentId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(response: 200, description: 'Retry dijadwalkan'),
        new OA\Response(response: 409, description: 'Sudah tercatat di blockchain'),
        new OA\Response(response: 422, description: 'Pembayaran belum sukses'),
    ]
)]

// =========================================================================
// TELEGRAM
// =========================================================================

#[OA\Post(
    path: '/telegram/link-code',
    summary: 'Generate kode untuk link akun Telegram (Anggota)',
    security: [['sanctum' => []]],
    tags: ['Telegram'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Kode link Telegram',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'code', type: 'string', example: 'ABC123'),
                    new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
                ]),
            ])
        ),
    ]
)]
#[OA\Post(
    path: '/telegram/reminders/send',
    summary: 'Kirim pengingat tagihan via Telegram (Bendahara)',
    security: [['sanctum' => []]],
    tags: ['Telegram'],
    responses: [new OA\Response(response: 200, description: 'Pengingat berhasil dijadwalkan')]
)]
#[OA\Get(
    path: '/notifications',
    summary: 'Riwayat notifikasi pengguna yang login',
    security: [['sanctum' => []]],
    tags: ['Telegram'],
    responses: [new OA\Response(response: 200, description: 'List notifikasi')]
)]

// =========================================================================
// WEBHOOKS
// =========================================================================

#[OA\Post(
    path: '/webhooks/payment',
    summary: 'Webhook notifikasi pembayaran dari Midtrans',
    description: "Dipanggil otomatis oleh Midtrans setelah transaksi diproses. Tidak memerlukan autentikasi Bearer.\n\n**Alur pemrosesan:**\n1. Verifikasi `signature_key` menggunakan SHA-512(`order_id` + `status_code` + `gross_amount` + `server_key`). Tolak jika tidak cocok (HTTP 400).\n2. Cari `Payment` berdasarkan `order_id`. Jika tidak ditemukan, catat sebagai `skipped` dan kembalikan HTTP 200.\n3. Cocokkan `gross_amount` dengan `payment.amount` di database. Tolak jika berbeda (HTTP 400).\n4. Cek idempotensi: jika kombinasi `transaction_id:transaction_status` sudah pernah diproses, kembalikan HTTP 200 tanpa aksi.\n5. Petakan `transaction_status` + `fraud_status` ke status internal (`success`, `failed`, `expired`, `pending`).\n6. Jika payment sudah berstatus final (`success`/`failed`/`expired`), catat sebagai `skipped`.\n7. Update `Payment` dan `Bill` secara atomik dalam satu DB transaction.\n8. Jika status baru adalah `success`: dispatch job `RecordPaymentOnChain` dan `SendPaymentNotification`.",
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['order_id', 'transaction_id', 'transaction_status', 'gross_amount', 'status_code', 'signature_key'],
            properties: [
                new OA\Property(property: 'order_id', type: 'string', example: 'KL-1-ABCD1234', description: 'Referensi order dari KosLedger'),
                new OA\Property(property: 'transaction_id', type: 'string', example: 'abc-123-def', description: 'ID transaksi unik dari Midtrans'),
                new OA\Property(property: 'transaction_status', type: 'string', enum: ['capture', 'settlement', 'pending', 'deny', 'cancel', 'expire', 'failure'], description: 'Status transaksi dari Midtrans'),
                new OA\Property(property: 'fraud_status', type: 'string', enum: ['accept', 'challenge', 'deny'], description: 'Hasil fraud detection (hanya untuk metode kartu kredit)'),
                new OA\Property(property: 'payment_type', type: 'string', example: 'bank_transfer', description: 'Metode pembayaran yang digunakan'),
                new OA\Property(property: 'gross_amount', type: 'string', example: '800000.00', description: 'Nominal transaksi dalam string desimal'),
                new OA\Property(property: 'status_code', type: 'string', example: '200', description: 'Kode status HTTP dari Midtrans'),
                new OA\Property(property: 'signature_key', type: 'string', description: 'SHA-512(order_id + status_code + gross_amount + server_key)'),
            ]
        )
    ),
    tags: ['Webhooks'],
    responses: [
        new OA\Response(response: 200, description: 'Webhook berhasil diproses atau di-skip (idempoten)'),
        new OA\Response(response: 400, description: 'Signature tidak valid atau nominal tidak cocok'),
    ]
)]
#[OA\Post(
    path: '/webhooks/telegram',
    summary: 'Webhook update dari Telegram Bot',
    description: "Dipanggil otomatis oleh Telegram setiap ada pesan masuk ke bot. Tidak memerlukan autentikasi Bearer.\n\n**Verifikasi:** Header `X-Telegram-Bot-Api-Secret-Token` harus cocok dengan `TELEGRAM_WEBHOOK_SECRET` di konfigurasi server.\n\n**Alur pemrosesan:**\n1. Validasi header `X-Telegram-Bot-Api-Secret-Token`. Tolak jika tidak cocok (HTTP 401).\n2. Parsing payload update dari Telegram.\n3. Jika pesan berformat `/start {kode}`: cari `TelegramLinkCode` yang valid (belum dipakai & belum expired).\n4. Jika kode valid: simpan `telegram_chat_id` ke user terkait, tandai kode sebagai `used`, kirim konfirmasi ke user via Telegram.\n5. Jika kode tidak valid/expired: kirim pesan error ke user via Telegram.",
    tags: ['Webhooks'],
    parameters: [
        new OA\Parameter(
            name: 'X-Telegram-Bot-Api-Secret-Token',
            in: 'header',
            required: true,
            description: 'Secret token yang dikonfigurasi saat mendaftarkan webhook ke Telegram',
            schema: new OA\Schema(type: 'string')
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            description: 'Struktur Update object dari Telegram Bot API',
            properties: [
                new OA\Property(property: 'update_id', type: 'integer', example: 123456789),
                new OA\Property(property: 'message', type: 'object', properties: [
                    new OA\Property(property: 'message_id', type: 'integer', example: 1),
                    new OA\Property(property: 'text', type: 'string', example: '/start ABC123', description: 'Format `/start {kode}` digunakan untuk linking akun.'),
                    new OA\Property(property: 'chat', type: 'object', properties: [
                        new OA\Property(property: 'id', type: 'integer', example: 987654321, description: 'Chat ID Telegram pengguna'),
                        new OA\Property(property: 'type', type: 'string', example: 'private'),
                    ]),
                    new OA\Property(property: 'from', type: 'object', properties: [
                        new OA\Property(property: 'id', type: 'integer', example: 987654321),
                        new OA\Property(property: 'first_name', type: 'string', example: 'Budi'),
                    ]),
                ]),
            ]
        )
    ),
    responses: [
        new OA\Response(response: 200, description: 'Update berhasil diproses'),
        new OA\Response(response: 401, description: 'Secret token tidak valid'),
    ]
)]
class SwaggerEndpoints {}
