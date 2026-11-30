<?php

namespace App\Http\Controllers\Swagger;

use OpenApi\Attributes as OA;

#[OA\Info(
    title: 'KosLedger API',
    version: '1.0.0',
    description: 'REST API untuk sistem manajemen kos KosLedger. Autentikasi menggunakan Laravel Sanctum (Bearer Token).',
    contact: new OA\Contact(email: 'admin@kosledger.id')
)]
#[OA\Server(url: '/api', description: 'Local Development Server')]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'Token',
    description: 'Token dari response POST /auth/login'
)]
#[OA\Tag(name: 'Auth', description: 'Login & logout')]
#[OA\Tag(name: 'Dashboard', description: 'Ringkasan data per role')]
#[OA\Tag(name: 'Users', description: 'Manajemen pengguna (Admin)')]
#[OA\Tag(name: 'Rooms', description: 'Manajemen kamar')]
#[OA\Tag(name: 'Occupancies', description: 'Penempatan penghuni')]
#[OA\Tag(name: 'Bills', description: 'Tagihan sewa')]
#[OA\Tag(name: 'Payments', description: 'Pembayaran & checkout')]
#[OA\Tag(name: 'Transactions', description: 'Kas masuk/keluar (Bendahara)')]
#[OA\Tag(name: 'Reports', description: 'Laporan keuangan & hunian')]
#[OA\Tag(name: 'ChainRecords', description: 'Audit blockchain Sepolia')]
#[OA\Tag(name: 'Telegram', description: 'Notifikasi & link Telegram')]
#[OA\Tag(name: 'Webhooks', description: 'Webhook Midtrans & Telegram')]
class SwaggerInfo {}
