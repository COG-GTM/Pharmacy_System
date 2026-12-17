<?php

namespace Tests\Traits;

use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait UsesSqliteSchema
{
    /**
     * Migrations that cannot run in order on a fresh SQLite database: the clients table
     * references areas before it exists and its address columns are later dropped together
     * with a foreign key, which SQLite cannot alter. The table is created in its final shape instead.
     * The countries charify migration only changes MySQL column types with raw MODIFY statements.
     */
    protected array $replacedMigrations = [
        '2014_10_12_000000_create_clients_table.php',
        '2023_04_01_160056_drop_address_columns_from_clients_table.php',
        '2023_04_05_104316_charify_countries_table.php',
    ];

    protected function setUpSqliteSchema(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true, 'database.connections.sqlite.database' => ':memory:']);

        Schema::create('clients', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->enum('gender', ['Male', 'Female']);
            $table->date('date_of_birth');
            $table->string('avatar_image');
            $table->string('phone');
            $table->timestamp('email_verified_at')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users');
        });

        $migrations = collect(glob(database_path('migrations/*.php')))
            ->reject(fn ($path) => in_array(basename($path), $this->replacedMigrations, true))
            ->map(fn ($path) => 'database/migrations/'.basename($path))
            ->values()
            ->all();

        $this->artisan('migrate', ['--path' => $migrations])->assertSuccessful();
        $this->seed(RoleSeeder::class);
    }
}
