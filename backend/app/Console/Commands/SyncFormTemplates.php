<?php

namespace App\Console\Commands;

use App\Models\LandingPage;
use App\Models\Tenant;
use App\Support\DefaultForms;
use App\Support\FormPages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * فرم‌های «رزومه استخدام» و «آنالیز مشتری» مرکز دمو را قالب پیش‌فرض همهٔ مراکز می‌کند.
 * فرم‌های مبدأ تغییر نمی‌کنند؛ فرم ویرایش‌شده یا پاسخ‌گرفتهٔ هیچ مرکزی بازنویسی نمی‌شود. اول با --dry-run ببینید.
 */
class SyncFormTemplates extends Command
{
    protected $signature = 'forms:sync-templates {--from=demo : مرکز مبدأ} {--dry-run : فقط گزارش؛ چیزی ذخیره نمی‌شود}';
    protected $description = 'Publish the demo clinic forms as the default templates of every clinic';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $source = Tenant::query()->find($this->option('from'));
        if (! $source) {
            $this->error('مرکز مبدأ پیدا نشد: '.$this->option('from'));

            return self::FAILURE;
        }

        $templates = $source->run(fn () => array_map(fn ($titles) => $this->findForm($titles), DefaultForms::TEMPLATES));
        $previous = [];
        foreach ($templates as $key => $template) {
            $previous[$key] = [DefaultForms::template($key), DefaultForms::bundled($key)];
            if (! $template) {
                $this->warn("{$key}: فرمی با عنوان «".DefaultForms::TEMPLATES[$key][0].'» در مرکز مبدأ نیست؛ قالب فعلی می‌ماند.');
                continue;
            }
            $this->info(sprintf('%s ← «%s» (%d سؤال)', $key, $template['title'], count(FormPages::questions($template['content']))));
            if (! $dryRun) {
                File::ensureDirectoryExists(dirname(DefaultForms::syncedPath($key)));
                File::put(DefaultForms::syncedPath($key), json_encode($template, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            }
        }
        if ($dryRun) {
            return self::SUCCESS;
        }

        foreach (Tenant::query()->whereKeyNot($source->getKey())->get() as $tenant) {
            try {
                $done = $tenant->run(function () use ($previous) {
                    $done = [];
                    foreach (array_keys(DefaultForms::TEMPLATES) as $key) {
                        if (DefaultForms::refresh($key, $previous[$key])) {
                            $done[] = "{$key}: به‌روز شد";
                        } elseif ($key !== DefaultForms::EMPLOYMENT && DefaultForms::install($key)) {
                            // رزومه را مهاجرت قبلی به همه داده است؛ مرکزی که آن را ویرایش یا حذف کرده نسخهٔ دوم نمی‌گیرد.
                            $done[] = "{$key}: اضافه شد";
                        }
                    }

                    return $done;
                });
                $this->line($tenant->getTenantKey().': '.($done ? implode('، ', $done) : 'تغییری لازم نبود'));
            } catch (Throwable $error) {
                report($error);
                $this->error($tenant->getTenantKey().': '.$error->getMessage());
            }
        }

        return self::SUCCESS;
    }

    private function findForm(array $titles): ?array
    {
        if (! FormPages::supported()) {
            return null;
        }
        foreach ($titles as $title) {
            $form = LandingPage::query()->where('kind', FormPages::KIND)->where('title', 'like', "%{$title}%")
                ->where('title', 'not like', '%(کپی)%')->orderByDesc('updated_at')->first();
            if ($form) {
                return DefaultForms::fromForm($form);
            }
        }

        return null;
    }
}
