<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $fillable = [
        'sender_id',
        'receiver_id',
        'message',
        'file_attachment',
        'deleted',
    ];

    // optional: accessor to get full URL of file
    public function getFileUrlAttribute()
    {
        if (!$this->file_attachment) return null;
        return asset('storage/' . $this->file_attachment);
    }
}
