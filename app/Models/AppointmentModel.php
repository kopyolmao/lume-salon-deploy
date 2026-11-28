<?php

namespace App\Models;

use CodeIgniter\Model;

class AppointmentModel extends Model
{
    protected $table = 'appointments';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'reference_number', 'customer_id', 'visit_id', 'stylist_id', 'service_id', 'appointment_date',
        'start_time', 'end_time', 'status', 'is_overtime',
        'payment_expires_at', 'confirmed_at', 'started_at', 'cancelled_at', 'expired_at', 'completed_at',
    ];
    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
}
