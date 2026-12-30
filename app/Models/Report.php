<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Report extends Model
{
    protected $fillable = ['user_id', 'report_type', 'start_date', 'end_date', 'generated_at'];
    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'generated_at' => 'datetime',
        ];
    }
    public function user() { return $this->belongsTo(User::class); }
}