<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalDocument extends Model
{
    protected $fillable = ['activity_id', 'unit_id', 'letter_number', 'surveyors', 'locations', 'start_date', 'end_date', 'status', 'signatory_id', 'signature_type', 'signatory_position'];
    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    public function signatory()
    {
        return $this->belongsTo(Signatory::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function assignedSurveyors()
    {
        return $this->belongsToMany(User::class, 'operational_document_surveyor');
    }

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }
}
