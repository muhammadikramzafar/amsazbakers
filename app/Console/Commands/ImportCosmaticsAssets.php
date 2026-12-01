<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ImportCosmaticsAssets extends Command
{
    protected $signature = 'import:cosmatics-assets {--base=C:\laravel\cosmatics-assets}';

    protected $description = 'Import categories, brands, and products (with images) from the cosmatics-assets folder';

    /** Brand name typo corrections found in Products.xlsx */
    private array $brandNameFixes = [
        "L'Or\u{FFFD}al Paris" => "L'Oréal Paris",
        "Neutrogen\n" => 'Neutrogena',
        '`Bliss Kiss' => 'Bliss Kiss',
        'NYX Professional Makeup' => 'NYX',
    ];

    /** Brands referenced by products but missing from brands.csv — generate placeholder logos */
    private array $placeholderBrands = [
        'Antonio Banderas' => '#2c2c2c',
        'Swiss Arabian' => '#6b3f1d',
        'Rare Beauty' => '#d63384',
        'Huda Beauty' => '#8b1e3f',
        'Fenty Beauty' => '#1a1a2e',
        'Bliss Kiss' => '#e07a5f',
    ];

    public function handle(): int
    {
        $base = rtrim((string) $this->option('base'), '\\/');

        $this->importBrands($base);
        $this->importPlaceholderBrands();
        $this->importCategories($base);
        $this->importProducts($base);

        $this->info('Import complete.');

        return self::SUCCESS;
    }

    private function importBrands(string $base): void
    {
        $csvPath = "{$base}/brands/brands.csv";
        $imagesDir = "{$base}/brands/brands-images";

        $rows = $this->readCsv($csvPath);
        $header = array_map('trim', array_shift($rows));

        $count = 0;
        foreach ($rows as $row) {
            $data = array_combine($header, $row);
            $slug = trim($data['slug']);
            $name = trim($data['name']);

            $logoPath = $this->copyImageBySlug($imagesDir, 'brands', $slug, 'brands');

            Brand::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'logo' => $logoPath,
                    'is_active' => (bool) ((int) $data['is_active']),
                ]
            );
            $count++;
        }

        $this->info("Brands imported: {$count}");
    }

    private function importPlaceholderBrands(): void
    {
        foreach ($this->placeholderBrands as $name => $color) {
            $slug = Str::slug($name);
            if (Brand::where('slug', $slug)->exists()) {
                continue;
            }

            $initial = collect(explode(' ', $name))->map(fn ($w) => mb_substr($w, 0, 1))->join('');
            $logoPath = $this->generateSvgLogo($slug, mb_strtoupper($initial), $color, '#ffffff');

            Brand::create([
                'name' => $name,
                'slug' => $slug,
                'logo' => $logoPath,
                'is_active' => true,
            ]);
        }
    }

    private function importCategories(string $base): void
    {
        $csvPath = "{$base}/Categories/categories_export.csv";
        $imagesDir = "{$base}/Categories/Categories-images";

        $rows = $this->readCsv($csvPath);
        $header = array_map('trim', array_shift($rows));

        $parentSlugById = [];

        foreach ($rows as $row) {
            $data = array_combine($header, $row);
            $slug = trim($data['slug']);
            $name = trim($data['name']);
            $description = trim($data['description']);
            $parentSlug = trim($data['parent_slug'] ?? '');

            $imagePath = $this->copyImageBySlug($imagesDir, 'categories', $slug, 'categories-');

            $category = Category::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'description' => $description !== '' ? $description : null,
                    'image' => $imagePath,
                    'is_active' => true,
                ]
            );

            $parentSlugById[$category->id] = $parentSlug;
        }

        foreach ($parentSlugById as $categoryId => $parentSlug) {
            $parentId = $parentSlug !== ''
                ? optional(Category::where('slug', $parentSlug)->first())->id
                : null;
            Category::where('id', $categoryId)->update(['parent_id' => $parentId]);
        }

        $this->info('Categories imported: ' . count($rows));
    }

    private function importProducts(string $base): void
    {
        $csvPath = "{$base}/Products/products_export.csv";
        $imagesDir = "{$base}/Products/products-images";

        $rows = $this->readCsv($csvPath);
        $header = array_map('trim', array_shift($rows));

        $count = 0;
        foreach ($rows as $row) {
            $data = array_combine($header, $row);

            $name = trim($data['Name']);
            $slug = trim($data['Slug']);
            $categoryName = trim($data['Category']);
            $brandName = $this->brandNameFixes[$data['Brand']] ?? trim($data['Brand']);

            $category = Category::where('name', $categoryName)->first();
            $brand = Brand::where('name', $brandName)->first();

            $imagePath = $this->copyProductImage($imagesDir, $slug, trim($data['Images']));

            Product::updateOrCreate(
                ['slug' => $slug],
                [
                    'category_id' => $category?->id,
                    'brand_id' => $brand?->id,
                    'name' => $name,
                    'short_description' => trim($data['Meta Description']) ?: null,
                    'description' => trim($data['Description']) ?: null,
                    'price' => (float) $data['Price'],
                    'sale_price' => $data['Sales price'] !== '' ? (float) $data['Sales price'] : null,
                    'stock_qty' => rand(15, 120),
                    'images' => $imagePath ? [$imagePath] : [],
                    'is_featured' => trim($data['Featured']) === 'Featured',
                    'is_active' => trim($data['is_active']) === 'Active',
                    'seo_title' => trim($data['seo_title']) ?: null,
                    'seo_description' => trim($data['seo_description']) ?: null,
                    'seo_keywords' => trim($data['seo_keywords']) ?: null,
                ]
            );
            $count++;
        }

        $this->info("Products imported: {$count}");
    }

    /**
     * @return array<int, array<int, string>>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    private function copyImageBySlug(string $sourceDir, string $destFolder, string $slug, string $prefix = ''): ?string
    {
        $extensions = ['png', 'jpg', 'jpeg', 'webp', 'svg'];

        foreach ($extensions as $ext) {
            $candidate = "{$sourceDir}/{$prefix}{$slug}.{$ext}";
            if (file_exists($candidate)) {
                $destPath = "{$destFolder}/{$slug}.{$ext}";
                $destFull = storage_path("app/public/{$destPath}");
                if (!is_dir(dirname($destFull))) {
                    mkdir(dirname($destFull), 0777, true);
                }
                copy($candidate, $destFull);

                return $destPath;
            }
        }

        return null;
    }

    private function copyProductImage(string $sourceDir, string $slug, string $csvImageName): ?string
    {
        $extensions = ['jpg', 'jpeg', 'png', 'webp'];

        foreach ($extensions as $ext) {
            $candidate = "{$sourceDir}/{$slug}.{$ext}";
            if (file_exists($candidate)) {
                return $this->copyProductFile($candidate, $slug, $ext);
            }
        }

        if ($csvImageName !== '' && file_exists("{$sourceDir}/{$csvImageName}")) {
            $ext = pathinfo($csvImageName, PATHINFO_EXTENSION) ?: 'jpg';

            return $this->copyProductFile("{$sourceDir}/{$csvImageName}", $slug, $ext);
        }

        return null;
    }

    private function copyProductFile(string $source, string $slug, string $ext): string
    {
        $destPath = "products/{$slug}.{$ext}";
        $destFull = storage_path("app/public/{$destPath}");
        if (!is_dir(dirname($destFull))) {
            mkdir(dirname($destFull), 0777, true);
        }
        copy($source, $destFull);

        return $destPath;
    }

    private function generateSvgLogo(string $slug, string $initial, string $bgColor, string $textColor): string
    {
        $path = "brands/{$slug}.svg";
        $dest = storage_path("app/public/{$path}");

        $fontSize = strlen($initial) > 2 ? '28' : '34';

        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 120" width="240" height="120">
  <defs>
    <linearGradient id="grad_{$slug}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" style="stop-color:{$bgColor};stop-opacity:1" />
      <stop offset="100%" style="stop-color:{$bgColor}CC;stop-opacity:1" />
    </linearGradient>
  </defs>
  <rect width="240" height="120" rx="12" fill="url(#grad_{$slug})"/>
  <rect x="0" y="0" width="240" height="120" rx="12" fill="rgba(255,255,255,0.08)"/>
  <text x="120" y="68" font-family="Georgia, 'Times New Roman', serif" font-size="{$fontSize}"
        font-weight="bold" fill="{$textColor}" text-anchor="middle"
        letter-spacing="2">{$initial}</text>
</svg>
SVG;

        if (!is_dir(dirname($dest))) {
            mkdir(dirname($dest), 0777, true);
        }
        file_put_contents($dest, $svg);

        return $path;
    }
}
