<?php

namespace App\Models;

use CodeIgniter\Model;

class StylistScheduleModel extends Model
{
    protected $table = 'stylist_schedules';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'stylist_id', 'day_of_week', 'start_time', 'end_time', 'is_working_day',
    ];
    protected $useTimestamps = false;
}
