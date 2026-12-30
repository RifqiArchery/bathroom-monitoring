<?php

namespace App\Docs;

use OpenApi\Attributes as OA;

#[OA\Info(
    title: 'Bathroom IoT Monitoring API',
    version: '1.0.0',
    description: 'REST API Documentation for Bathroom IoT Monitoring System.'
)]

#[OA\Server(
    url: 'http://localhost:8000',
    description: 'Local Development Server'
)]

#[OA\SecurityScheme(
    securityScheme: 'bearerAuth',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'Token',
    description: 'Global API Bearer Token used by all ESP devices.'
)]

#[OA\Tag(
    name: 'Bathroom Monitoring',
    description: 'API untuk monitoring status dan pengiriman data kamar mandi.'
)]

/**
 * GET Bathroom Status
 */
#[OA\Get(
    path: '/api/bathroom/status',
    operationId: 'getBathroomStatus',
    tags: ['Bathroom Monitoring'],
    summary: 'Get all bathroom status',
    description: 'Mengambil status seluruh kamar mandi beserta informasi perangkat, baterai, dan waktu terakhir perangkat aktif.',
    responses: [
        new OA\Response(
            response: 200,
            description: 'Data berhasil diambil',
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'success',
                        type: 'boolean',
                        example: true
                    ),
                    new OA\Property(
                        property: 'data',
                        type: 'array',
                        items: new OA\Items(
                            properties: [
                                new OA\Property(property: 'id', type: 'integer', example: 1),
                                new OA\Property(property: 'name', type: 'string', example: 'Kamar Mandi 1'),
                                new OA\Property(property: 'code', type: 'string', example: 'BATH-001'),
                                new OA\Property(property: 'location', type: 'string', nullable: true, example: 'Lantai 1'),
                                new OA\Property(property: 'door_state', type: 'string', enum: ['open', 'closed'], example: 'closed'),
                                new OA\Property(property: 'occupancy_status', type: 'string', enum: ['occupied', 'vacant'], example: 'occupied'),
                                new OA\Property(property: 'device_code', type: 'string', nullable: true, example: 'ESP8266_001'),
                                new OA\Property(property: 'battery_percent', type: 'integer', nullable: true, example: 85),
                                new OA\Property(property: 'last_seen_at', type: 'string', nullable: true, example: '2026-12-29 10:30:00'),
                            ],
                            type: 'object'
                        )
                    ),
                ],
                type: 'object'
            )
        ),
    ]
)]

/**
 * POST Update Bathroom Data
 */
#[OA\Post(
    path: '/api/bathroom/update',
    operationId: 'updateBathroom',
    tags: ['Bathroom Monitoring'],
    summary: 'Update bathroom sensor data',
    description: 'Menerima data sensor dari ESP8266/ESP32. Status okupansi ditentukan otomatis berdasarkan kondisi pintu.',
    security: [['bearerAuth' => []]],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['device_code', 'door_state'],
            properties: [
                new OA\Property(
                    property: 'device_code',
                    type: 'string',
                    example: 'ESP8266_001',
                    description: 'Identitas unik perangkat.'
                ),
                new OA\Property(
                    property: 'door_state',
                    type: 'string',
                    enum: ['open', 'closed'],
                    example: 'closed',
                    description: 'Kondisi pintu kamar mandi.'
                ),
                new OA\Property(
                    property: 'battery_percent',
                    type: 'integer',
                    nullable: true,
                    minimum: 0,
                    maximum: 100,
                    example: 85,
                    description: 'Persentase baterai perangkat (opsional).'
                ),
            ],
            type: 'object'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Data berhasil diperbarui',
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'success', type: 'boolean', example: true),
                    new OA\Property(property: 'message', type: 'string', example: 'Data kamar mandi berhasil diperbarui'),
                    new OA\Property(
                        property: 'data',
                        properties: [
                            new OA\Property(property: 'device_code', type: 'string', example: 'ESP8266_001'),
                            new OA\Property(property: 'door_state', type: 'string', example: 'closed'),
                            new OA\Property(property: 'occupancy_status', type: 'string', example: 'occupied'),
                            new OA\Property(property: 'battery_percent', type: 'integer', nullable: true, example: 85),
                            new OA\Property(property: 'last_seen_at', type: 'string', example: '2026-12-29 10:30:00'),
                        ],
                        type: 'object'
                    ),
                ],
                type: 'object'
            )
        ),
        new OA\Response(
            response: 401,
            description: 'Token tidak valid atau perangkat tidak terdaftar',
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'success', type: 'boolean', example: false),
                    new OA\Property(property: 'message', type: 'string', example: 'API token tidak valid atau belum dikonfigurasi.'),
                ]
            )
        ),
        new OA\Response(
            response: 422,
            description: 'Validasi request gagal',
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'message', type: 'string', example: 'The door state field is required.'),
                    new OA\Property(
                        property: 'errors',
                        type: 'object',
                        example: [
                            'door_state' => [
                                'The door state field is required.',
                            ],
                        ]
                    ),
                ]
            )
        ),
    ]
)]

class OpenApi {}
