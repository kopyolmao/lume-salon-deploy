<?php

namespace App\Models;

use CodeIgniter\Model;

class StylistSkillModel extends Model
{
    protected $table = 'stylist_skills';
    protected $primaryKey = 'stylist_id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'stylist_id', 'service_id',
    ];
    protected $useTimestamps = false;
}
