<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Forecast extends Model
{
    protected $table = 'forecasts';
    protected $fillable = ['product_id', 'user_id', 'period', 'horizon', 'confidence_level', 'status'];
    protected function casts(): array
    {
        return [
            'confidence_level' => 'decimal:2',
            'horizon' => 'integer',
        ];
    }
    public function product() { return $this->belongsTo(Product::class); }
    public function results() { return $this->hasMany(ForecastResult::class); }
}
