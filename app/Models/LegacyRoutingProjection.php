<?php

namespace App\Models;

use App\Services\LegacyRecordLinks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class LegacyRoutingProjection extends Model
{
    public const OUTSTANDING = ['pending', 'received', 'returned'];

    protected $primaryKey = 'document_id';

    public $incrementing = false;

    protected $guarded = ['document_id', 'legacy_document_id'];

    public function scopeWithHolder(Builder $query): Builder
    {
        return $query->leftJoin('legacy_users as holder', 'holder.id', '=', 'legacy_routing_projections.holder_id')
            ->leftJoin('legacy_record_associations as reservation', fn ($join) => $join
                ->on('reservation.reserved_legacy_user_id', '=', 'holder.id')
                ->on('reservation.reserved_legacy_user_id', '=', 'reservation.legacy_user_id')
                ->on('reservation.reserved_user_id', '=', 'reservation.user_id')
                ->whereIn('reservation.status', ['linked', 'confirmed'])->whereNull('reservation.unlinked_at')
                ->where('reservation.evidence', '!=', LegacyRecordLinks::PROFILE_CLAIM_EVIDENCE))
            ->leftJoin('users as employee', fn ($join) => $join->on('employee.id', '=', 'reservation.reserved_user_id')->where('employee.is_active', true))
            ->leftJoin('departments as current_department', 'current_department.id', '=', 'employee.department_id')
            ->select('legacy_routing_projections.*', 'holder.fname as holder_first', 'holder.lname as holder_last',
                'holder.department as holder_department', 'holder.status as holder_source_status',
                'employee.name as linked_employee', 'current_department.name as employee_department');
    }

    public function holderName(): string
    {
        return trim($this->holder_first.' '.$this->holder_last);
    }

    public function routingActions(): array
    {
        return match ($this->state) {
            'pending' => ['receive', 'decline'],
            'received', 'returned' => ['forward', 'close'],
            default => [],
        };
    }

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'received_at' => 'datetime',
            'delivered_at' => 'datetime',
            'seen_at' => 'datetime',
            'evidence' => 'array',
        ];
    }
}
