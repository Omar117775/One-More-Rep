<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Shipped database/data/arab_dishes.csv: complete, consistent and physically plausible (no database). */
class ArabDishesDatasetTest extends TestCase
{
    /** @return list<array<string, string>> */
    private function rows(): array
    {
        $lines = preg_split('/\r\n|\n|\r/', (string) file_get_contents(dirname(__DIR__, 2).'/database/data/arab_dishes.csv')) ?: [];
        $header = null;
        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '' || str_starts_with($line, '#')) {
                continue;
            }
            $cells = str_getcsv($line, ',', '"', '');
            if ($header === null) {
                $header = $cells;

                continue;
            }
            $this->assertCount(count($header), $cells, 'column count: '.$line);
            $rows[] = array_combine($header, $cells);
        }

        return $rows;
    }

    public function test_dataset_is_large_enough_and_slugs_are_unique(): void
    {
        $rows = $this->rows();
        $this->assertGreaterThanOrEqual(90, count($rows));
        $slugs = array_column($rows, 'slug');
        $this->assertSame($slugs, array_values(array_unique($slugs)));
        foreach ($slugs as $slug) {
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug);
        }
    }

    public function test_every_row_has_both_names_and_required_metadata(): void
    {
        foreach ($this->rows() as $row) {
            $this->assertNotSame('', trim($row['name_en']), $row['slug']);
            $this->assertNotSame('', trim($row['name_ar']), $row['slug']);
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $row['name_ar'], $row['slug']);
            $this->assertSame('dish', $row['kind'], $row['slug']);
            $this->assertSame('estimate', $row['data_quality'], $row['slug']);
            $this->assertNotSame('', trim($row['category']), $row['slug']);
            $this->assertStringContainsString('Estimate', $row['source_note'], $row['slug']);
            $this->assertLessThanOrEqual(500, mb_strlen($row['source_note']), $row['slug']);
            $this->assertNotSame('', $row['aliases_en'], $row['slug']);
            $portion = array_filter([$row['portion_name_en'], $row['portion_name_ar'], $row['portion_grams']], fn ($v) => $v !== '');
            $this->assertContains(count($portion), [0, 3], $row['slug'].' portion is all or nothing');
        }
    }

    public function test_energy_matches_atwater_factors_within_ten_percent_and_values_are_plausible(): void
    {
        foreach ($this->rows() as $row) {
            $kcal = (float) $row['kcal'];
            $atwater = 4 * (float) $row['protein_g'] + 4 * (float) $row['carbs_g'] + 9 * (float) $row['fat_g'];
            $this->assertGreaterThan(0, $kcal, $row['slug']);
            $this->assertLessThanOrEqual(900, $kcal, $row['slug']);
            $this->assertEqualsWithDelta($atwater, $kcal, max(3.0, 0.10 * $kcal), $row['slug'].' kcal vs Atwater');
            $this->assertLessThanOrEqual(100.0, (float) $row['protein_g'] + (float) $row['carbs_g'] + (float) $row['fat_g'], $row['slug'].' macros exceed 100 g');
            if ($row['fiber_g'] !== '') {
                $this->assertLessThanOrEqual((float) $row['carbs_g'] + 10, (float) $row['fiber_g'], $row['slug']);
            }
        }
    }

    public function test_required_dishes_are_present(): void
    {
        $slugs = array_column($this->rows(), 'slug');
        foreach (['koshari', 'ful-medames', 'taameya', 'falafel', 'molokhia', 'hawawshi', 'kebda-eskandarani', 'kabsa-chicken', 'mandi-lamb', 'mansaf',
            'kunafa-cheese', 'basbousa', 'om-ali', 'beef-burger', 'french-fries', 'cola', 'instant-noodles', 'baladi-bread'] as $slug) {
            $this->assertContains($slug, $slugs);
        }
    }
}
