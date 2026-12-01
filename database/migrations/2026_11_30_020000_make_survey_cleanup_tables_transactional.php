<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') return;
        // MySQL ALTER TABLE commits independently. Back up the database before running.
        // Already converted tables are skipped so an interrupted run can be retried.
        $tables = ['operational_documents', 'operational_document_surveyor', 'unit_competitor_visibilities', 'survey_branch_rules', 'survey_branch_rule_questions', 'survey_branch_rule_skipped_questions', 'survey_branch_rule_skipped_forms'];
        foreach ($tables as $table) {
            if (!Schema::hasTable($table)) continue;
            $engine = DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->where('table_name', $table)->selectRaw('ENGINE AS storage_engine')->first()?->storage_engine;
            if (strcasecmp((string) $engine, 'InnoDB') !== 0) DB::statement("ALTER TABLE `{$table}` ENGINE=InnoDB");
        }
    }

    public function down(): void
    {
        // Converting back would discard transactional protection.
    }
};
