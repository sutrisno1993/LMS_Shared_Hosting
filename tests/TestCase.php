<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits()
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            if (method_exists($pdo, 'sqliteCreateFunction')) {
                $pdo->sqliteCreateFunction('FIELD', function ($value, ...$list) {
                    $idx = array_search($value, $list, true);
                    return $idx === false ? 0 : $idx + 1;
                });
            }
            if (!Schema::hasTable('migrations')) {
                $this->artisan('migrate', ['--force' => true]);
            }
        }

        return parent::setUpTraits();
    }
}
