<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCheckApiTest extends TestCase
{
    public function test_health_endpoint_returns_200_and_expected_json_without_auth(): void
    {
        config()->set('services.sitab.branch', 'BEKASI');

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(200)
            ->assertExactJsonStructure(['ok', 'service', 'branch', 'database', 'server_time'])
            ->assertJson([
                'ok'       => true,
                'service'  => 'lms-smk11maret',
                'branch'   => 'BEKASI',
                'database' => 'ok',
            ]);

        $serverTime = $response->json('server_time');
        $this->assertNotFalse(\DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $serverTime));
    }

    public function test_health_endpoint_returns_503_when_database_connection_fails(): void
    {
        config()->set('services.sitab.branch', 'JAKARTA');

        DB::shouldReceive('connection')
            ->once()
            ->andThrow(new \RuntimeException('SQLSTATE[HY000] [2002] secret_db_host connection refused'));

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(503)
            ->assertExactJsonStructure(['ok', 'service', 'branch', 'database', 'server_time'])
            ->assertJson([
                'ok'       => false,
                'service'  => 'lms-smk11maret',
                'branch'   => 'JAKARTA',
                'database' => 'error',
            ]);

        $this->assertStringNotContainsString('secret_db_host', $response->getContent());
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
    }
}
