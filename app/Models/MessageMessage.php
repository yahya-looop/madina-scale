<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Contracts\Encryption\DecryptException;

class MessageMessage extends Model
{
    protected $fillable = ['conversation_id', 'sender_type', 'sender_id', 'sender_name', 'body_ciphertext', 'body_hash', 'message_type', 'edited_at', 'deleted_at', 'client_request_id'];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'deleted_at' => 'datetime', 'delivered_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function getBodyAttribute(): string
    {
        try {
            return Crypt::decryptString($this->body_ciphertext);
        } catch (DecryptException) {
            return '[Message unavailable: encryption key mismatch]';
        }
    }

    public function setBodyAttribute(string $value): void
    {
        $this->attributes['body_ciphertext'] = Crypt::encryptString($value);
        $this->attributes['body_hash'] = hash_hmac('sha256', mb_strtolower(trim($value)), (string) config('app.key'));
    }
}
