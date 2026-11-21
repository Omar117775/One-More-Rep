<?php

namespace App\Console\Commands;

use App\Models\Exercise;
use App\Models\ExerciseCategory;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class ExerciseContentReportCommand extends Command
{
    protected $signature = 'exercises:content-report';

    protected $description = 'Read-only completeness report for the public exercise catalog (aggregate counts only).';

    private const CHECKS = [
        'description' => 'description',
        'primary_muscles' => 'primary muscles',
        'secondary_muscles' => 'secondary muscles',
        'difficulty' => 'difficulty',
        'instructions' => 'instructions',
        'common_mistakes' => 'common mistakes',
        'safety_notes' => 'safety notes',
        'image_path' => 'image',
        'video_url' => 'video url',
    ];

    public function handle(): int
    {
        if (! Schema::hasColumn('exercises', 'content_status')) {
            $this->error('Exercise detail columns are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        $public = fn (): Builder => Exercise::query()->where('is_public', true);
        $this->info('Public exercises: '.$public()->count());
        $this->table(['content status', 'count'], [
            ['draft', $public()->where('content_status', 'draft')->count()],
            ['reviewed', $public()->where('content_status', 'reviewed')->count()],
        ]);

        $rows = [];
        foreach (self::CHECKS as $column => $label) {
            $rows[] = [$label, $public()->where(fn (Builder $q) => $this->missing($q, $column))->count()];
        }
        $this->table(['missing field', 'exercises'], $rows);

        $rows = [];
        $categories = ExerciseCategory::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);
        foreach ($categories as $category) {
            $inCategory = fn (): Builder => $public()->whereHas('categories', fn (Builder $q) => $q->whereKey($category->id));
            $rows[] = [
                $category->name,
                $inCategory()->count(),
                $inCategory()->where(fn (Builder $q) => $this->missing($q, 'description'))->count(),
                $inCategory()->whereNull('image_path')->count(),
                $inCategory()->where('content_status', 'reviewed')->count(),
            ];
        }
        $this->table(['category', 'exercises', 'no description', 'no image', 'reviewed'], $rows);

        return self::SUCCESS;
    }

    private function missing(Builder $query, string $column): Builder
    {
        $query->whereNull($column);
        if (in_array($column, ['description', 'instructions', 'video_url'], true)) {
            $query->orWhere($column, '');
        }
        if (in_array($column, ['primary_muscles', 'secondary_muscles', 'common_mistakes', 'safety_notes'], true)) {
            $query->orWhere($column, '[]');
        }

        return $query;
    }
}
