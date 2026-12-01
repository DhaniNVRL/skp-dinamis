<?php

namespace Tests\Feature;

use App\Http\Controllers\ActivityController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OperationalCalendarTest extends TestCase
{
    public function test_calendar_uses_complete_documents_with_valid_date_ranges(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('activities', function (Blueprint $table) { $table->id(); $table->string('name'); $table->timestamps(); });
        Schema::create('groups', function (Blueprint $table) { $table->id(); $table->string('name'); });
        Schema::create('units', function (Blueprint $table) { $table->id(); $table->string('name'); $table->unsignedBigInteger('group_id')->nullable(); });
        Schema::create('operational_documents', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('activity_id'); $table->unsignedBigInteger('unit_id');
            $table->string('status'); $table->text('surveyors')->nullable(); $table->text('locations')->nullable();
            $table->date('start_date')->nullable(); $table->date('end_date')->nullable();
        });
        DB::table('activities')->insert(['id' => 1, 'name' => 'Survei Contoh']);
        DB::table('groups')->insert(['id' => 1, 'name' => 'Group Contoh']);
        DB::table('units')->insert(['id' => 1, 'name' => 'Unit Contoh', 'group_id' => 1]);
        DB::table('operational_documents')->insert([
            ['id' => 1, 'activity_id' => 1, 'unit_id' => 1, 'status' => 'complete', 'surveyors' => "Satu\nDua", 'locations' => "Bogor\nJakarta", 'start_date' => '2026-12-30', 'end_date' => '2027-01-02'],
            ['id' => 2, 'activity_id' => 1, 'unit_id' => 1, 'status' => 'draft', 'surveyors' => null, 'locations' => null, 'start_date' => '2026-12-01', 'end_date' => '2026-12-01'],
            ['id' => 3, 'activity_id' => 1, 'unit_id' => 1, 'status' => 'complete', 'surveyors' => null, 'locations' => null, 'start_date' => '2026-12-10', 'end_date' => '2026-12-09'],
        ]);

        $events = app(ActivityController::class)->operationalIndex()->getData()['calendarEvents'];
        $this->assertCount(1, $events);
        $this->assertSame('2026-12-30', $events[0]['start']);
        $this->assertSame('2027-01-02', $events[0]['end']);
        $this->assertSame(['Satu', 'Dua'], $events[0]['person']);
        $this->assertSame(['Bogor', 'Jakarta'], $events[0]['location']);
        $this->assertSame('Unit Contoh', $events[0]['unit']);
        $this->assertSame('Group Contoh', $events[0]['group']);
    }
}
