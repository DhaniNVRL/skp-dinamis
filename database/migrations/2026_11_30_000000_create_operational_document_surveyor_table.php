<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('operational_document_surveyor', function (Blueprint $table) {
            $table->foreignId('operational_document_id')->constrained('operational_documents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['operational_document_id', 'user_id']);
            $table->index('user_id');
        });

        $candidates = [];
        $users = DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')
            ->leftJoin('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->whereRaw('LOWER(roles.name) = ?', ['surveyor'])
            ->select('users.id', 'users.username', 'user_profiles.fullname')->get();
        foreach ($users as $user) {
            foreach ([$user->username, $user->fullname] as $name) {
                $key = mb_strtolower(trim((string) $name));
                if ($key !== '') $candidates[$key][$user->id] = true;
            }
        }
        DB::table('operational_documents')->orderBy('id')->chunkById(200, function ($documents) use ($candidates) {
            $rows = [];
            foreach ($documents as $document) {
                $ids = [];
                foreach (preg_split('/\R/u', $document->surveyors ?? '') ?: [] as $name) {
                    $matches = array_keys($candidates[mb_strtolower(trim($name))] ?? []);
                    if (count($matches) === 1) $ids[$matches[0]] = true;
                }
                foreach (array_keys($ids) as $id) $rows[] = ['operational_document_id' => $document->id, 'user_id' => $id];
            }
            if ($rows) DB::table('operational_document_surveyor')->insert($rows);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operational_document_surveyor');
    }
};
