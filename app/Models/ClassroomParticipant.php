<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClassroomParticipant extends Model
{
    use HasFactory;

    protected $fillable = [
        'virtual_class_id',
        'user_id',
        'role',
        'joined_at',
        'left_at',
        'is_kicked',
        'is_muted_by_host',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
        'left_at' => 'datetime',
        'is_kicked' => 'boolean',
        'is_muted_by_host' => 'boolean',
    ];

    public function virtualClass()
    {
        return $this->belongsTo(VirtualClass::class, 'virtual_class_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
