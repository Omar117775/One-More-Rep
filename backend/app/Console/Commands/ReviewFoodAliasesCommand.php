<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Nutrition\Food\FoodAliasReviewer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class ReviewFoodAliasesCommand extends Command
{
    protected $signature = 'foods:review-aliases
        {file : Review decisions CSV (UTF-8, header alias,locale,decision,reason; decision = approve|pending)}
        {--reviewer= : User id of the reviewing super admin (required)}
        {--apply : Actually record the decisions (default is a dry run)}';

    protected $description = 'Apply recorded review decisions to curated food aliases (approve through the normal audited path, or annotate why they stay pending). Dry run unless --apply.';

    public function handle(FoodAliasReviewer $reviewer): int
    {
        if (! Schema::hasTable('food_aliases') || ! Schema::hasColumn('food_aliases', 'status')) {
            $this->error('The food_aliases review columns are missing. Run the pending migrations first.');

            return self::FAILURE;
        }

        $id = $this->option('reviewer');
        if (! is_string($id) || ! ctype_digit($id) || (int) $id < 1) {
            $this->error('--reviewer must be the numeric id of a super admin user.');

            return self::FAILURE;
        }
        $user = User::query()->find((int) $id);
        if ($user === null) {
            $this->error('The reviewer user does not exist.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');

        try {
            $stats = $reviewer->run((string) $this->argument('file'), $user, $apply);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        foreach ($stats as $metric => $value) {
            if (! is_array($value)) {
                $rows[] = [str_replace('_', ' ', $metric), $value];
            }
        }
        $this->table(['metric', 'count'], $rows);

        foreach ($stats['not_found_rows'] as $line) {
            $this->warn("Not found: {$line}");
        }
        foreach (array_slice($stats['problems'], 0, 50) as $problem) {
            $this->warn($problem);
        }

        $this->{$apply ? 'info' : 'warn'}($apply ? 'Review decisions recorded (audited with the reviewer id).' : 'Dry run: no changes were made. Re-run with --apply to record the decisions.');

        return self::SUCCESS;
    }
}
