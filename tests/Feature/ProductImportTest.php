<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    private User $admin;

    private int $unitId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->userWithRole('super_admin');
        $this->unitId = ProductUnit::where('name', 'Piece')->value('id');
    }

    /** @param list<list<string>> $rows */
    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();

        return new UploadedFile($path, 'products.xlsx', null, null, true);
    }

    private function import(UploadedFile $file, array $options = [])
    {
        return $this->actingAs($this->admin)->post('/api/products/import', [
            'file' => $file,
            'product_unit_id' => $this->unitId,
        ] + $options, ['Accept' => 'application/json']);
    }

    public function test_template_downloads_with_name_and_sku_headers(): void
    {
        $response = $this->actingAs($this->admin)->get('/api/products/import-template')->assertOk();

        $reader = new Reader;
        $reader->open($response->baseResponse->getFile()->getPathname());
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $this->assertSame(['NAME', 'SKU'], $row->toArray());
                break 2;
            }
        }
        $reader->close();
    }

    public function test_imports_products_without_brand_into_the_selected_unit(): void
    {
        $this->import($this->xlsx([
            ['NAME', 'SKU'],
            ['USB-C Cable 1m', 'ANK-001'],
            ['Power Bank', 'ANK-002'],
            ['', ''],
        ]))->assertOk()->assertJson(['ok' => true, 'created' => 2, 'updated' => 0, 'skipped' => 0]);

        $product = Product::where('code', 'ANK-002')->first();
        $this->assertSame('Power Bank', $product->name);
        $this->assertNull($product->brand_id);
        $this->assertSame($this->unitId, $product->product_unit_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'product.imported']);
    }

    public function test_any_invalid_row_imports_nothing_and_reports_row_numbers(): void
    {
        $this->import($this->xlsx([
            ['Name', 'Sku'],
            ['Good row', 'A-1'],
            ['Dup', 'A-1'],
            ['No sku', ''],
        ]))->assertUnprocessable()
            ->assertJsonPath('ok', false)
            ->assertJsonPath('errors.0.row', 3)
            ->assertJsonPath('errors.1.row', 4);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_existing_sku_is_skipped_or_name_updated(): void
    {
        $other = Brand::factory()->create();
        Product::factory()->create(['brand_id' => $other->id, 'code' => 'ANK-1', 'name' => 'Old name']);
        $rows = [['NAME', 'SKU'], ['New name', 'ANK-1']];

        $this->import($this->xlsx($rows))->assertJson(['created' => 0, 'updated' => 0, 'skipped' => 1]);
        $this->assertSame('Old name', Product::where('code', 'ANK-1')->value('name'));

        $this->import($this->xlsx($rows), ['update_existing' => '1'])->assertJson(['updated' => 1]);
        $product = Product::where('code', 'ANK-1')->first();
        $this->assertSame('New name', $product->name);
        $this->assertSame($other->id, $product->brand_id, 'Updating keeps the existing brand.');
    }

    public function test_csv_and_wrong_headers(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'imp').'.csv';
        file_put_contents($csv, "sku,name\nC-1,Cable\n");
        $this->import(new UploadedFile($csv, 'p.csv', 'text/csv', null, true))->assertOk()->assertJson(['created' => 1]);

        $this->import($this->xlsx([['Product', 'Price'], ['x', '1']]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.message', 'Header row must contain NAME and SKU. Download the template to get the right format.');
    }

    public function test_only_product_managers_can_import(): void
    {
        $staff = $this->userWithRole('staff', [Branch::factory()->create()]);

        $this->actingAs($staff)->getJson('/api/products/import-template')->assertForbidden();
        $this->actingAs($staff)->post('/api/products/import', ['file' => $this->xlsx([['NAME', 'SKU']])], ['Accept' => 'application/json'])->assertForbidden();
    }
}
