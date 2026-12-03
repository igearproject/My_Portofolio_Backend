<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes are added one by one and skipped when they already exist, so
     * this migration is safe to run on databases that were tuned manually.
     *
     * @var array<int, array{0: string, 1: string, 2: array<int, string>}>
     */
    private array $indexes = [
        ['pages', 'pages_publish_publish_time_index', ['publish', 'publish_time']],
        ['list_components', 'list_components_page_id_order_number_index', ['page_id', 'order_number']],
        ['message_list', 'message_list_created_at_index', ['created_at']],
        ['images', 'images_created_at_index', ['created_at']],
        ['components', 'components_name_index', ['name']],
    ];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        foreach ($this->indexes as [$table, $name, $columns]) {
            if (! Schema::hasTable($table) || Schema::hasIndex($table, $name)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                $blueprint->index($columns, $name);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        foreach ($this->indexes as [$table, $name]) {
            if (! Schema::hasTable($table) || ! Schema::hasIndex($table, $name)) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($name) {
                $blueprint->dropIndex($name);
            });
        }
    }
};
