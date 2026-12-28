<?php
namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Support\ActivityLogFormatter as Fmt;
use Illuminate\Console\Command;

/**
 * One-off: fills actor_label / subject_label on rows written before names were kept.
 * Names come from the record as it is now, or from the attributes stored in the row (deleted
 * records). Rows with no actor stay unlabelled and show as "System / not recorded".
 */
class BackfillActivityLogLabels extends Command
{
    protected $signature = 'activity-logs:backfill-labels {--dry-run : Count what would change, write nothing}';

    protected $description = 'Fill in names on older activity-log rows (best effort, safe to run again)';

    public function handle(): int
    {
        $query = ActivityLog::query()->with('actor')->where(fn ($q) => $q
            ->where(fn ($w) => $w->whereNull('subject_label')->whereNotNull('model_type'))
            ->orWhere(fn ($w) => $w->whereNull('actor_label')->whereNotNull('actor_id')));

        $total = (clone $query)->count();
        $this->info("{$total} rows without names.");
        if (! $total || $this->option('dry-run')) {
            return self::SUCCESS;
        }

        $done = 0;
        $bar  = $this->output->createProgressBar($total);
        $query->chunkById(500, function ($rows) use (&$done, $bar) {
            foreach ($rows as $log) {
                $updates = [];
                if (! $log->subject_label && $log->model_type && class_exists($log->model_type)) {
                    $attrs = $log->changes['old'] ?? $log->changes['new'] ?? [];
                    $label = (is_array($attrs) && $attrs ? Fmt::subjectLabel($log->model_type, $log->model_id, $attrs) : null)
                        ?? Fmt::name($log->model_type, $log->model_id);
                    if ($label) {
                        $updates['subject_label'] = mb_substr($label, 0, 191);
                    }
                }
                if (! $log->actor_label && $log->actor) {
                    $updates['actor_label'] = mb_substr((string) Fmt::personLabel($log->actor), 0, 191) ?: null;
                }
                if (array_filter($updates)) {
                    // Query update: the log itself is never observed or re-logged.
                    ActivityLog::whereKey($log->id)->update(array_filter($updates));
                    $done++;
                }
                $bar->advance();
            }
        });
        $bar->finish();
        $this->newLine();
        $this->info("Named {$done} rows. The rest have no record or name left to use.");

        return self::SUCCESS;
    }
}
