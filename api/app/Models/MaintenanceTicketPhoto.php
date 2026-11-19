<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaintenanceTicketPhoto extends Model
{
    public $timestamps = false;

    protected $fillable = ['maintenance_ticket_id', 'path', 'sort_order'];

    public function maintenanceTicket()
    {
        return $this->belongsTo(MaintenanceTicket::class);
    }
}
