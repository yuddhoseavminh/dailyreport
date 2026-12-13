<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Imports products from an Excel/CSV file with the columns NAME and SKU.
 * The unit is chosen once for the whole file; imported products have no brand until one is assigned.
 * All rows are validated first; if any row is invalid nothing is written.
 */
class ProductImportService
{
    public const HEADERS = ['NAME', 'SKU'];

    public const MAX_ROWS = 5000;

    /** Header aliases accepted in uploaded files (case-insensitive). */
    private const ALIASES = [
        'name' => 'name', 'product' => 'name', 'product name' => 'name',
        'sku' => 'sku', 'code' => 'sku', 'product code' => 'sku',
    ];

    /** Writes the import template to a temporary file and returns its path. */
    public function template(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        $options = new Options;
        $options->setColumnWidth(40, 1);
        $options->setColumnWidth(24, 2);

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Products');
        $writer->addRow(Row::fromValuesWithStyle(self::HEADERS, new Style(fontBold: true, fontColor: 'FFFFFF', backgroundColor: '1E3A8A')));

        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');
        foreach ([
            ['How to fill the Products sheet'],
            ['NAME', 'Product name (required).'],
            ['SKU', 'Unique product code (required). An existing SKU is updated or skipped, as chosen when importing.'],
            [],
            ['The unit is selected in the import window. Brands can be assigned later on the Products page.'],
        ] as $line) {
            $writer->addRow(Row::fromValues($line));
        }
        $writer->close();

        return $path;
    }

    /**
     * @param  array{unit_id: int, update_existing: bool}  $options
     * @return array{ok: bool, created: int, updated: int, skipped: int, errors: list<array{row: int, message: string}>}
     */
    public function import(string $path, string $extension, array $options): array
    {
        [$rows, $errors] = $this->read($path, $extension);

        $unit = ProductUnit::findOrFail($options['unit_id']);
        $existing = Product::withTrashed()->whereIn('code', array_column($rows, 'sku'))->get()->keyBy(fn ($p) => mb_strtolower($p->code));
        $seen = [];

        foreach ($rows as $r) {
            $line = $r['line'];
            if ($r['name'] === '' || $r['sku'] === '') {
                $errors[] = ['row' => $line, 'message' => 'NAME and SKU are both required.'];

                continue;
            }
            if (mb_strlen($r['name']) > 200 || mb_strlen($r['sku']) > 50) {
                $errors[] = ['row' => $line, 'message' => 'Value too long (NAME max 200, SKU max 50 characters).'];
            }
            $skuKey = mb_strtolower($r['sku']);
            if (isset($seen[$skuKey])) {
                $errors[] = ['row' => $line, 'message' => "SKU {$r['sku']} is repeated (first on row {$seen[$skuKey]})."];
            }
            $seen[$skuKey] ??= $line;

            if (($p = $existing->get($skuKey)) && $p->trashed()) {
                $errors[] = ['row' => $line, 'message' => "SKU {$r['sku']} belongs to a deleted product."];
            }
        }

        if ($rows === [] && $errors === []) {
            $errors[] = ['row' => 1, 'message' => 'The file has no product rows.'];
        }

        $result = ['ok' => false, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => $errors];
        if ($errors !== []) {
            usort($result['errors'], fn ($a, $b) => $a['row'] <=> $b['row']);

            return $result;
        }

        DB::transaction(function () use ($rows, $options, $unit, $existing, &$result) {
            foreach ($rows as $r) {
                $product = $existing->get(mb_strtolower($r['sku']));

                if (! $product) {
                    Product::create([
                        'code' => $r['sku'], 'name' => $r['name'], 'brand_id' => null,
                        'product_unit_id' => $unit->id, 'is_active' => true,
                    ]);
                    $result['created']++;
                } elseif ($options['update_existing'] && $product->fill(['name' => $r['name']])->isDirty()) {
                    // Only the name is updated; an existing product keeps its brand and unit.
                    $product->save();
                    $result['updated']++;
                } else {
                    $result['skipped']++;
                }
            }

            AuditLogger::log('product.imported', null, null, collect($result)->except('errors')->all() + [
                'rows' => count($rows), 'unit' => $unit->name,
            ]);
        });

        $result['ok'] = true;

        return $result;
    }

    /**
     * @return array{0: list<array{line: int, name: string, sku: string}>, 1: list<array{row: int, message: string}>}
     */
    private function read(string $path, string $extension): array
    {
        $reader = in_array($extension, ['csv', 'txt'], true) ? new CsvReader : new XlsxReader;
        $reader->open($path);

        $rows = [];
        $errors = [];
        $map = null;
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = array_map(fn ($v) => trim((string) ($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)), $row->toArray());
                    if (implode('', $cells) === '') {
                        continue;
                    }
                    if ($map === null) {
                        $map = $this->headerMap($cells);
                        if (count(array_unique($map)) < 2) {
                            return [[], [['row' => $line, 'message' => 'Header row must contain NAME and SKU. Download the template to get the right format.']]];
                        }

                        continue;
                    }
                    if (count($rows) >= self::MAX_ROWS) {
                        $errors[] = ['row' => $line, 'message' => 'Too many rows: import at most '.self::MAX_ROWS.' products per file.'];

                        break 2;
                    }
                    $rows[] = [
                        'line' => $line,
                        'name' => $cells[array_search('name', $map, true)] ?? '',
                        'sku' => $cells[array_search('sku', $map, true)] ?? '',
                    ];
                }
                break; // Only the first sheet holds products; the template's 2nd sheet is instructions.
            }
        } finally {
            $reader->close();
        }

        return [$rows, $errors];
    }

    /** @return array<int, string> column index => field */
    private function headerMap(array $cells): array
    {
        $map = [];
        foreach ($cells as $i => $cell) {
            $key = self::ALIASES[mb_strtolower(preg_replace('/\s+/', ' ', $cell))] ?? null;
            if ($key && ! in_array($key, $map, true)) {
                $map[$i] = $key;
            }
        }

        return $map;
    }
}
