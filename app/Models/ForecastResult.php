<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ForecastResult extends Model
{
    protected $table = 'forecast_results';
    protected $fillable = ['forecast_id', 'forecast_date', 'predicted_sales', 'lower_bound', 'upper_bound', 'actual_sales'];
    protected function casts(): array
    {
        return [
            'forecast_date' => 'date',
            'predicted_sales' => 'decimal:2',
            'lower_bound' => 'decimal:2',
            'upper_bound' => 'decimal:2',
            'actual_sales' => 'decimal:2',
        ];
    }
    public function forecast() { return $this->belongsTo(Forecast::class); }
}
