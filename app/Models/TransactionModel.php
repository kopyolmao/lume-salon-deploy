<?php

namespace App\Models;

use CodeIgniter\Model;

class TransactionModel extends Model
{
    protected $table = 'transactions';
    protected $primaryKey = 'id';
    protected $returnType = 'array';
    protected $allowedFields = [
        'appointment_id', 'visit_id', 'total_amount', 'deposit_percentage', 'deposit_amount',
        'remaining_balance', 'paymongo_payment_intent_id', 'paymongo_checkout_session_id',
        'paymongo_payment_id', 'paymongo_refund_id', 'payment_method', 'paid_at', 'payment_status',
    ];
    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';
}
