<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductColor extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'name',
        'code',
        'extra_price',
        'sku',
        'image',      // Primary/thumbnail image
        'images',     // JSON array of all color images
        'is_active',
    ];

    protected $casts = [
        'extra_price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    /**
     * Product relation
     */
    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * Sizes relation - Get all sizes for this color variation
     */
    public function sizes()
    {
        return $this->hasMany(ProductSize::class, 'product_color_id', 'id');
    }

    /**
     * Get images JSON as array
     */
    public function getImagesArrayAttribute()
    {
        if ($this->images) {
            if (is_array($this->images)) {
                return $this->images;
            }
            $decoded = json_decode($this->images, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    /**
     * Get all image URLs
     */
    public function getAllImageUrlsAttribute()
    {
        $urls = [];
        $allImages = $this->all_images_array;

        foreach ($allImages as $image) {
            if (file_exists(public_path($image))) {
                $urls[] = asset($image);
            }
        }

        return $urls;
    }

    /**
     * Get color image URL
     */
    public function getImageUrlAttribute()
    {
        if ($this->image && file_exists(public_path($this->image))) {
            return asset($this->image);
        }

        $imagesArray = $this->images_array;
        if (!empty($imagesArray[0]) && file_exists(public_path($imagesArray[0]))) {
            return asset($imagesArray[0]);
        }

        return null;
    }

    /**
     * Get color image or default product image for display
     */
    public function getDisplayImageAttribute()
    {
        if ($this->image_url) {
            return $this->image_url;
        }

        if ($this->product && $this->product->image_url) {
            return $this->product->image_url;
        }

        return asset('assets/images/no-image.png');
    }

    /**
     * Get all images as array (combines 'image' and 'images' fields)
     */
    public function getAllImagesArrayAttribute()
    {
        $allImages = [];

        if ($this->image) {
            $allImages[] = $this->image;
        }

        $imagesArray = [];
        if ($this->images) {
            if (is_string($this->images)) {
                $imagesArray = json_decode($this->images, true) ?? [];
            } elseif (is_array($this->images)) {
                $imagesArray = $this->images;
            }
        }

        if (method_exists($this, 'colorImages') && $this->relationLoaded('colorImages')) {
            foreach ($this->colorImages as $colorImage) {
                if (!in_array($colorImage->image_path, $allImages)) {
                    $allImages[] = $colorImage->image_path;
                }
            }
        }

        $allImages = array_merge($allImages, $imagesArray);

        return array_values(array_unique($allImages));
    }

    /**
     * Get images count
     */
    public function getImagesCountAttribute()
    {
        return count($this->all_images_array);
    }

    /**
     * Check if color has multiple images
     */
    public function getHasMultipleImagesAttribute()
    {
        return $this->images_count > 1;
    }

    /**
     * Get total stock across all sizes of this color
     */
    public function getTotalStockAttribute()
    {
        return (int) $this->sizes()->sum('stock');
    }

    /**
     * Check if this color has any stock
     */
    public function getInStockAttribute()
    {
        return $this->total_stock > 0;
    }

    /**
     * Count of available (active + in-stock) sizes
     */
    public function getAvailableSizesCountAttribute()
    {
        return $this->sizes()->active()->inStock()->count();
    }

    /**
     * Count of total sizes for this color
     */
    public function getTotalSizesCountAttribute()
    {
        return $this->sizes()->count();
    }

    /**
     * Get minimum price for this color (from sizes)
     */
    public function getMinPriceAttribute()
    {
        $minPrice = $this->sizes()->min('extra_price');
        $basePrice = $this->product ? $this->product->final_price : 0;
        return $basePrice + ($minPrice ?? 0);
    }

    /**
     * Get maximum price for this color (from sizes)
     */
    public function getMaxPriceAttribute()
    {
        $maxPrice = $this->sizes()->max('extra_price');
        $basePrice = $this->product ? $this->product->final_price : 0;
        return $basePrice + ($maxPrice ?? 0);
    }

    /**
     * Get price range for this color
     */
    public function getPriceRangeAttribute()
    {
        $min = $this->min_price;
        $max = $this->max_price;

        if ($min == $max) {
            return '₹' . number_format($min, 2);
        }

        return '₹' . number_format($min, 2) . ' - ₹' . number_format($max, 2);
    }

    /**
     * Get active sizes for this color
     */
    public function getActiveSizesAttribute()
    {
        return $this->sizes()->active()->get();
    }

    /**
     * Get in-stock sizes for this color
     */
    public function getInStockSizesAttribute()
    {
        return $this->sizes()->active()->inStock()->get();
    }

    /**
     * Get out-of-stock sizes for this color
     */
    public function getOutOfStockSizesAttribute()
    {
        return $this->sizes()->active()->outOfStock()->get();
    }

    /**
     * Check if color is available (has at least one size in stock)
     */
    public function getIsAvailableAttribute()
    {
        return $this->is_active && $this->in_stock;
    }

    /**
     * Get stock status summary
     */
    public function getStockStatusAttribute()
    {
        $total = $this->total_stock;
        $available = $this->available_sizes_count;
        $totalSizes = $this->total_sizes_count;

        if ($total == 0) {
            return [
                'text' => 'Out of Stock',
                'class' => 'danger',
                'icon' => '❌'
            ];
        }

        if ($total <= 5) {
            return [
                'text' => 'Low Stock (' . $total . ' left)',
                'class' => 'warning',
                'icon' => '⚠️'
            ];
        }

        return [
            'text' => 'In Stock (' . $available . '/' . $totalSizes . ' sizes)',
            'class' => 'success',
            'icon' => '✅'
        ];
    }

    /**
     * Get sizes grouped by availability
     */
    public function getSizesGroupedAttribute()
    {
        return [
            'in_stock' => $this->in_stock_sizes,
            'out_of_stock' => $this->out_of_stock_sizes,
        ];
    }

    // ==================== HELPER METHODS ====================

    /**
     * Add an image to this color
     */
    public function addImage($imagePath)
    {
        $images = $this->all_images_array;
        $images[] = $imagePath;

        $this->update([
            'images' => json_encode(array_values(array_unique($images))),
            'image' => $this->image ?? $imagePath,
        ]);

        return $this;
    }

    /**
     * Remove an image from this color
     */
    public function removeImage($imagePath)
    {
        $images = $this->all_images_array;
        $images = array_values(array_filter($images, function ($img) use ($imagePath) {
            return $img !== $imagePath;
        }));

        if (file_exists(public_path($imagePath))) {
            @unlink(public_path($imagePath));
        }

        $this->update([
            'images' => json_encode($images),
            'image' => $this->image === $imagePath ? ($images[0] ?? null) : $this->image,
        ]);

        return $this;
    }

    /**
     * Set primary image
     */
    public function setPrimaryImage($imagePath)
    {
        $this->update(['image' => $imagePath]);
        return $this;
    }

    /**
     * Get available sizes list as simple array
     */
    public function getAvailableSizesListAttribute()
    {
        return $this->sizes()
            ->active()
            ->inStock()
            ->pluck('size')
            ->toArray();
    }

    // ==================== BOOT METHOD ====================

    /**
     * Boot method for model events
     */
    protected static function boot()
    {
        parent::boot();

        static::deleting(function ($color) {
            if ($color->image && file_exists(public_path($color->image))) {
                @unlink(public_path($color->image));
            }

            $imagesArray = [];
            if ($color->images) {
                if (is_string($color->images)) {
                    $imagesArray = json_decode($color->images, true) ?? [];
                } elseif (is_array($color->images)) {
                    $imagesArray = $color->images;
                }
            }

            foreach ($imagesArray as $image) {
                if (file_exists(public_path($image))) {
                    @unlink(public_path($image));
                }
            }

            if (method_exists($color, 'colorImages')) {
                foreach ($color->colorImages as $colorImage) {
                    if (file_exists(public_path($colorImage->image_path))) {
                        @unlink(public_path($colorImage->image_path));
                    }
                    $colorImage->delete();
                }
            }
        });
    }
}
