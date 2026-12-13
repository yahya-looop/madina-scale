<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierCodSettlementJournal extends Model
{
    protected $fillable = ['courier_cod_settlement_id', 'location_id', 'journal_entry_id'];

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(CourierCodSettlement::class, 'courier_cod_settlement_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
