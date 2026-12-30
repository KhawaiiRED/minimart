<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AuditLog extends Model
{
    protected $fillable = ['event', 'subject_type', 'subject_id', 'subject_name', 'changes', 'user_id'];
    protected function casts(): array { return ['changes' => 'array']; }
    public function user() { return $this->belongsTo(User::class); }
}
