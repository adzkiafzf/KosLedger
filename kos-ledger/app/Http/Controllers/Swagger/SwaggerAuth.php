<?php

namespace App\Http\Controllers\Swagger;

use OpenApi\Attributes as OA;

// =========================================================================
// AUTH
// =========================================================================

#[OA\Post(
    path: '/auth/login',
    summary: 'Login pengguna',
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['username', 'password'],
            properties: [
                new OA\Property(property: 'username', type: 'string', example: 'bendahara01'),
                new OA\Property(property: 'password', type: 'string', example: 'password'),
            ]
        )
    ),
    tags: ['Auth'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Login berhasil',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'token', type: 'string', example: '1|abc123...'),
                new OA\Property(property: 'user', type: 'object', properties: [
                    new OA\Property(property: 'id', type: 'integer', example: 1),
                    new OA\Property(property: 'name', type: 'string', example: 'Budi Santoso'),
                    new OA\Property(property: 'role', type: 'string', example: 'bendahara'),
                ]),
            ])
        ),
        new OA\Response(response: 422, description: 'Kredensial tidak valid'),
    ]
)]
#[OA\Post(
    path: '/auth/logout',
    summary: 'Logout pengguna',
    security: [['sanctum' => []]],
    tags: ['Auth'],
    responses: [new OA\Response(response: 200, description: 'Logout berhasil')]
)]
#[OA\Get(
    path: '/auth/me',
    summary: 'Data pengguna yang sedang login',
    security: [['sanctum' => []]],
    tags: ['Auth'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Data user',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'id', type: 'integer'),
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'role', type: 'string', enum: ['admin', 'bendahara', 'anggota', 'pemilik']),
                ]),
            ])
        ),
    ]
)]

// =========================================================================
// DASHBOARD
// =========================================================================

#[OA\Get(
    path: '/dashboard/admin',
    summary: 'Ringkasan dashboard Admin',
    security: [['sanctum' => []]],
    tags: ['Dashboard'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Statistik kamar & penghuni',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'total_rooms', type: 'integer'),
                    new OA\Property(property: 'occupied_rooms', type: 'integer'),
                    new OA\Property(property: 'available_rooms', type: 'integer'),
                    new OA\Property(property: 'active_tenants', type: 'integer'),
                    new OA\Property(property: 'active_occupancies', type: 'integer'),
                ]),
            ])
        ),
    ]
)]
#[OA\Get(
    path: '/dashboard/treasurer',
    summary: 'Ringkasan dashboard Bendahara',
    security: [['sanctum' => []]],
    tags: ['Dashboard'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Statistik kas & tagihan',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'total_income', type: 'integer'),
                    new OA\Property(property: 'total_expense', type: 'integer'),
                    new OA\Property(property: 'balance', type: 'integer'),
                    new OA\Property(property: 'unpaid_bills', type: 'integer'),
                    new OA\Property(property: 'unpaid_amount', type: 'integer'),
                ]),
            ])
        ),
    ]
)]
#[OA\Get(
    path: '/dashboard/member',
    summary: 'Ringkasan dashboard Anggota',
    security: [['sanctum' => []]],
    tags: ['Dashboard'],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Tagihan & status penghuni',
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'object', properties: [
                    new OA\Property(property: 'unpaid_bills', type: 'integer'),
                    new OA\Property(property: 'nearest_due', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'linked_telegram', type: 'boolean'),
                ]),
            ])
        ),
    ]
)]
#[OA\Get(
    path: '/dashboard/owner',
    summary: 'Ringkasan dashboard Pemilik',
    security: [['sanctum' => []]],
    tags: ['Dashboard'],
    responses: [new OA\Response(response: 200, description: 'KPI finansial & hunian')]
)]

// =========================================================================
// USERS
// =========================================================================

#[OA\Get(
    path: '/users',
    summary: 'Daftar semua pengguna (Admin)',
    security: [['sanctum' => []]],
    tags: ['Users'],
    responses: [new OA\Response(response: 200, description: 'Paginated list pengguna')]
)]
#[OA\Post(
    path: '/users',
    summary: 'Buat pengguna baru (Admin)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['name', 'username', 'password', 'role'],
            properties: [
                new OA\Property(property: 'name', type: 'string', example: 'Andi Wijaya'),
                new OA\Property(property: 'username', type: 'string', example: 'andi01'),
                new OA\Property(property: 'password', type: 'string', example: 'secret123'),
                new OA\Property(property: 'role', type: 'string', enum: ['admin', 'bendahara', 'anggota', 'pemilik']),
                new OA\Property(property: 'phone', type: 'string', example: '08123456789'),
            ]
        )
    ),
    tags: ['Users'],
    responses: [
        new OA\Response(response: 201, description: 'Pengguna berhasil dibuat'),
        new OA\Response(response: 422, description: 'Validasi gagal'),
    ]
)]
#[OA\Get(
    path: '/users/{id}',
    summary: 'Detail pengguna (Admin)',
    security: [['sanctum' => []]],
    tags: ['Users'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [
        new OA\Response(response: 200, description: 'Data pengguna'),
        new OA\Response(response: 404, description: 'Tidak ditemukan'),
    ]
)]
#[OA\Put(
    path: '/users/{id}',
    summary: 'Update pengguna (Admin)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'name', type: 'string'),
            new OA\Property(property: 'phone', type: 'string'),
        ])
    ),
    tags: ['Users'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [new OA\Response(response: 200, description: 'Pengguna diperbarui')]
)]
#[OA\Patch(
    path: '/users/{id}/deactivate',
    summary: 'Nonaktifkan pengguna (Admin)',
    security: [['sanctum' => []]],
    tags: ['Users'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [new OA\Response(response: 200, description: 'Pengguna dinonaktifkan')]
)]

// =========================================================================
// ROOMS
// =========================================================================

#[OA\Get(
    path: '/rooms',
    summary: 'Daftar kamar (Admin & Bendahara)',
    security: [['sanctum' => []]],
    tags: ['Rooms'],
    responses: [new OA\Response(response: 200, description: 'Paginated list kamar')]
)]
#[OA\Post(
    path: '/rooms',
    summary: 'Tambah kamar baru (Admin)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['room_number', 'monthly_rate'],
            properties: [
                new OA\Property(property: 'room_number', type: 'string', example: 'A01'),
                new OA\Property(property: 'monthly_rate', type: 'integer', example: 800000),
                new OA\Property(property: 'type', type: 'string', example: 'Standard'),
                new OA\Property(property: 'capacity', type: 'integer', example: 1),
            ]
        )
    ),
    tags: ['Rooms'],
    responses: [new OA\Response(response: 201, description: 'Kamar berhasil dibuat')]
)]
#[OA\Get(
    path: '/rooms/{id}',
    summary: 'Detail kamar',
    security: [['sanctum' => []]],
    tags: ['Rooms'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [new OA\Response(response: 200, description: 'Data kamar')]
)]
#[OA\Put(
    path: '/rooms/{id}',
    summary: 'Update kamar (Admin)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        content: new OA\JsonContent(properties: [
            new OA\Property(property: 'monthly_rate', type: 'integer'),
            new OA\Property(property: 'status', type: 'string', enum: ['available', 'occupied', 'maintenance']),
        ])
    ),
    tags: ['Rooms'],
    parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
    responses: [new OA\Response(response: 200, description: 'Kamar diperbarui')]
)]

// =========================================================================
// OCCUPANCIES
// =========================================================================

#[OA\Get(
    path: '/occupancies',
    summary: 'Daftar penempatan penghuni (Admin)',
    security: [['sanctum' => []]],
    tags: ['Occupancies'],
    responses: [new OA\Response(response: 200, description: 'Paginated list penempatan')]
)]
#[OA\Post(
    path: '/occupancies',
    summary: 'Buat penempatan baru (Admin)',
    security: [['sanctum' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['user_id', 'room_id', 'start_date'],
            properties: [
                new OA\Property(property: 'user_id', type: 'integer', example: 5),
                new OA\Property(property: 'room_id', type: 'integer', example: 2),
                new OA\Property(property: 'start_date', type: 'string', format: 'date', example: '2025-01-01'),
            ]
        )
    ),
    tags: ['Occupancies'],
    responses: [
        new OA\Response(response: 201, description: 'Penempatan berhasil dibuat'),
        new OA\Response(response: 409, description: 'Kamar sudah terisi atau penghuni sudah punya kamar'),
    ]
)]
class SwaggerAuth {}
