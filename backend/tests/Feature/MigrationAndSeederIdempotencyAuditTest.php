<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Migration & Seeder Idempotency Audit Test (Audit 496 Parameter ROB - Issue #219).
 *
 * Menguji:
 * 1. 0 tabel manual: 100% tabel aplikasi di DB berasal dari Schema::create('...') literal di database/migrations/.
 * 2. Migrasi aman dijalankan ulang: migrate:rollback -> migrate dan migrate:refresh berjalan tanpa error.
 * 3. Seeder 100% idempoten: db:seed dijalankan 2x berturut-turut tanpa error dan tanpa duplikasi baris.
 */
class MigrationAndSeederIdempotencyAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_zero_manual_tables_all_database_tables_exist_in_migrations(): void
    {
        $migrationTables = [];
        $finder = (new Finder)->files()->in(database_path('migrations'))->name('*.php');

        foreach ($finder as $file) {
            $content = (string) file_get_contents($file->getRealPath());
            if (preg_match_all("/Schema::create\s*\(\s*['\"]([a-zA-Z0-9_]+)['\"]/", $content, $matches)) {
                foreach ($matches[1] as $tableName) {
                    $migrationTables[] = $tableName;
                }
            }
        }

        $migrationTables = array_values(array_unique($migrationTables));

        $ignoredSystemTables = ['migrations', 'sqlite_sequence'];
        $dbTables = array_values(array_filter(
            Schema::getTableListing(schemaQualified: false),
            fn (string $table): bool => ! in_array($table, $ignoredSystemTables, true)
        ));

        $tablesWithoutMigration = array_values(array_diff($dbTables, $migrationTables));

        $this->assertContains('activity_log', $migrationTables, 'Tabel activity_log harus didefinisikan via Schema::create literal.');
        $this->assertContains('activity_log', $dbTables, 'Tabel activity_log harus terbentuk di database.');
        $this->assertEmpty(
            $tablesWithoutMigration,
            'Tidak boleh ada tabel manual tanpa migration. Ditemukan: '.implode(', ', $tablesWithoutMigration)
        );
        $this->assertCount(0, $tablesWithoutMigration);
    }

    public function test_migrations_are_safe_to_rollback_and_refresh(): void
    {
        $rollbackExit = Artisan::call('migrate:rollback');
        $this->assertSame(0, $rollbackExit);

        $migrateExit = Artisan::call('migrate');
        $this->assertSame(0, $migrateExit);

        $refreshExit = Artisan::call('migrate:refresh');
        $this->assertSame(0, $refreshExit);

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('rooms'));
        $this->assertTrue(Schema::hasTable('bookings'));
        $this->assertTrue(Schema::hasTable('activity_log'));
        $this->assertTrue(Schema::hasColumns('activity_log', ['id', 'log_name', 'description', 'event', 'properties', 'batch_uuid']));
    }

    public function test_database_seeder_is_idempotent_when_run_twice(): void
    {
        $firstRun = Artisan::call('db:seed');
        $this->assertSame(0, $firstRun);

        $usersCountFirst = User::count();
        $roomsCountFirst = Room::count();
        $this->assertGreaterThanOrEqual(2, $usersCountFirst);
        $this->assertGreaterThanOrEqual(3, $roomsCountFirst);

        // Jalankan db:seed kedua kali berturut-turut
        $secondRun = Artisan::call('db:seed');
        $this->assertSame(0, $secondRun);

        $this->assertSame($usersCountFirst, User::count(), 'Seeder tidak boleh menggandakan baris pada tabel users.');
        $this->assertSame($roomsCountFirst, Room::count(), 'Seeder tidak boleh menggandakan baris pada tabel rooms.');
    }
}
