<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClassroomMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'virtual_class_id',
        'user_id',
        'sender_name',
        'sender_role',
        'is_system',
        'content',
    ];

    protected $casts = [
        'is_system' => 'boolean',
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
