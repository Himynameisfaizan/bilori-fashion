<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductSize extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'product_color_id',
        'size',
        'extra_price',
        'stock',
        'sku',
        'is_active',
    ];

    protected $casts = [
        'extra_price' => 'decimal:2',
        'stock' => 'integer',
        'is_active' => 'boolean',
    ];

    // ==================== RELATIONSHIPS ====================

    /**
     * Product relation
     */
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * Color relation - Links size to specific color variation
     */
    public function color()
    {
        return $this->belongsTo(ProductColor::class, 'product_color_id', 'id');
    }

    // ==================== SCOPES ====================

    /**
     * Scope for active sizes only
     */
    public function scopeActive($query)
    {
        return $query->whereIn('is_active', ['1', 1, true]);
    }

    /**
     * Scope for inactive sizes
     */
    public function scopeInactive($query)
    {
        return $query->whereIn('is_active', ['0', 0, false]);
    }

    /**
     * Scope for sizes that are in stock
     */
    public function scopeInStock($query)
    {
        return $query->where('stock', '>', 0);
    }

    /**
     * Scope for low stock items
     */
    public function scopeLowStock($query, $threshold = 5)
    {
        return $query->where('stock', '>', 0)
            ->where('stock', '<=', $threshold);
    }

    /**
     * Scope for out of stock items
     */
    public function scopeOutOfStock($query)
    {
        return $query->where('stock', '<=', 0);
    }

    /**
     * Scope for specific color
     */
    public function scopeForColor($query, $colorId)
    {
        return $query->where('product_color_id', (string) $colorId);
    }

    // ==================== ACCESSORS ====================

    public function getInStockAttribute()
    {
        return $this->stock > 0;
    }

    public function getIsLowStockAttribute()
    {
        return $this->stock > 0 && $this->stock <= 5;
    }

    public function getIsOutOfStockAttribute()
    {
        return $this->stock <= 0;
    }

    public function getFormattedNameAttribute()
    {
        $name = 'Size: ' . $this->size;

        if ($this->extra_price > 0) {
            $name .= ' (+₹' . number_format($this->extra_price, 2) . ')';
        }

        return $name;
    }

    public function getFullNameAttribute()
    {
        $name = $this->size;

        if ($this->color) {
            $name = $this->color->name . ' - ' . $name;
        }

        if ($this->extra_price > 0) {
            $name .= ' (+₹' . number_format($this->extra_price, 2) . ')';
        }

        return $name;
    }

    public function getAvailabilityStatusAttribute()
    {
        if ($this->is_out_of_stock) {
            return [
                'text' => 'Out of Stock',
                'class' => 'text-danger',
                'bg_class' => 'bg-danger',
                'icon' => '❌',
                'stock' => 0,
            ];
        }

        if ($this->is_low_stock) {
            return [
                'text' => 'Only ' . $this->stock . ' left',
                'class' => 'text-warning',
                'bg_class' => 'bg-warning',
                'icon' => '⚠️',
                'stock' => $this->stock,
            ];
        }

        return [
            'text' => 'In Stock (' . $this->stock . ' available)',
            'class' => 'text-success',
            'bg_class' => 'bg-success',
            'icon' => '✅',
            'stock' => $this->stock,
        ];
    }

    public function getStockStatusTextAttribute()
    {
        return $this->availability_status['text'];
    }

    public function getStockStatusClassAttribute()
    {
        return $this->availability_status['class'];
    }

    public function getHasExtraPriceAttribute()
    {
        return $this->extra_price > 0;
    }

    public function getFinalPriceAttribute()
    {
        $basePrice = $this->product ? $this->product->final_price : 0;
        return $basePrice + $this->extra_price;
    }

    public function getPriceDifferenceAttribute()
    {
        if ($this->extra_price > 0) {
            return '+₹' . number_format($this->extra_price, 2);
        }
        return null;
    }

    public function getFormattedPriceAttribute()
    {
        return '₹' . number_format($this->final_price, 2);
    }

    public function getBasePriceAttribute()
    {
        return $this->product ? $this->product->final_price : 0;
    }

    public function getFullSkuAttribute()
    {
        if ($this->color && $this->color->sku) {
            return $this->color->sku . '-' . $this->sku;
        }
        return $this->sku ?? (($this->product ? $this->product->sku : 'PRD') . '-' . strtoupper($this->size));
    }

    public function getColorNameAttribute()
    {
        return $this->color ? $this->color->name : null;
    }

    public function getColorCodeAttribute()
    {
        return $this->color ? $this->color->code : '#000000';
    }

    public function getColorImageAttribute()
    {
        if ($this->color) {
            return $this->color->image_url;
        }
        return null;
    }

    public function getColorImagesAttribute()
    {
        if ($this->color) {
            return $this->color->all_image_urls;
        }
        return [];
    }

    public function getColorImageUrlAttribute()
    {
        if ($this->color && $this->color->image_url) {
            return $this->color->image_url;
        }

        if ($this->color && !empty($this->color->all_image_urls[0])) {
            return $this->color->all_image_urls[0];
        }

        return $this->product ? $this->product->image_url : asset('assets/images/no-image.png');
    }

    public function getDisplayNameAttribute()
    {
        $parts = [];

        if ($this->color) {
            $parts[] = $this->color->name;
        }

        $parts[] = $this->size;

        return implode(' - ', $parts);
    }

    public function getIsLastAvailableForColorAttribute()
    {
        if (!$this->color) {
            return false;
        }

        $availableSizes = $this->color->sizes()
            ->active()
            ->inStock()
            ->where('id', '!=', $this->id)
            ->count();

        return $availableSizes === 0;
    }

    public function getSiblingSizesAttribute()
    {
        if (!$this->product_color_id) {
            return collect([]);
        }

        return self::where('product_color_id', (string) $this->product_color_id)
            ->where('id', '!=', $this->id)
            ->active()
            ->get();
    }

    public function getSiblingSizesCountAttribute()
    {
        return $this->sibling_sizes->count();
    }

    // ==================== HELPER METHODS ====================

    public function decreaseStock($quantity = 1)
    {
        if ($this->stock >= $quantity) {
            $this->decrement('stock', $quantity);
            return true;
        }
        return false;
    }

    public function increaseStock($quantity = 1)
    {
        $this->increment('stock', $quantity);
        return true;
    }

    public function belongsToColor($colorId)
    {
        return (string) $this->product_color_id === (string) $colorId;
    }

    public function hasEnoughStock($quantity = 1)
    {
        return $this->stock >= $quantity;
    }

    public function canReserve($quantity = 1)
    {
        return $this->is_active && $this->hasEnoughStock($quantity);
    }

    public function activate()
    {
        return $this->update(['is_active' => '1']);
    }

    public function deactivate()
    {
        return $this->update(['is_active' => '0']);
    }

    public function toggleActive()
    {
        return $this->update(['is_active' => $this->is_active ? '0' : '1']);
    }

    public function updateStock($quantity)
    {
        return $this->update(['stock' => max(0, $quantity)]);
    }

    public function addStock($quantity)
    {
        return $this->increment('stock', $quantity);
    }

    public function getProductInfo()
    {
        return [
            'product_name' => $this->product ? $this->product->name : 'N/A',
            'size' => $this->size,
            'color' => $this->color_name,
            'color_code' => $this->color_code,
            'price' => $this->final_price,
            'sku' => $this->full_sku,
            'stock' => $this->stock,
            'is_available' => $this->canReserve(),
        ];
    }

    // ==================== BOOT METHOD ====================

    protected static function boot()
    {
        parent::boot();

        // Auto-generate SKU if not provided
        static::creating(function ($size) {
            if (empty($size->sku)) {
                $base = 'PRD';
                $colorPrefix = '';
                $sizeSuffix = strtoupper($size->size);

                if ($size->product) {
                    $base = $size->product->sku ?: 'PRD';
                }

                if ($size->color && $size->color->sku) {
                    $colorPrefix = $size->color->sku;
                }

                $sku = $base;
                if ($colorPrefix) {
                    $sku .= '-' . $colorPrefix;
                }
                $sku .= '-' . $sizeSuffix;

                $originalSku = $sku;
                $count = 1;
                while (static::where('sku', $sku)->exists()) {
                    $sku = $originalSku . '-' . $count;
                    $count++;
                }

                $size->sku = $sku;
            }
        });

        // Update parent product's stock when size stock changes
        static::saved(function ($size) {
            if ($size->product && method_exists($size->product, 'hasSizeVariations') && $size->product->hasSizeVariations()) {
                $totalStock = $size->product->sizes()->sum('stock');
                $size->product->updateQuietly(['stock_quantity' => $totalStock]);
            }
        });

        // Cleanup when size is deleted
        static::deleted(function ($size) {
            if ($size->product && method_exists($size->product, 'hasSizeVariations') && $size->product->hasSizeVariations()) {
                $totalStock = $size->product->sizes()->sum('stock');
                $size->product->updateQuietly(['stock_quantity' => $totalStock]);
            }
        });
    }
}
