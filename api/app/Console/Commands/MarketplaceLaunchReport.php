<?php

namespace App\Console\Commands;

use App\Models\CatalogCategory;
use App\Models\MarketplacePlan;
use Illuminate\Console\Command;

/** Prints the prices, allowances and category fields in force, as Markdown, for client sign-off. Read-only. */
class MarketplaceLaunchReport extends Command
{
    protected $signature = 'marketplace:launch-report';

    protected $description = 'Print plan prices, quotas and category fields as Markdown for client approval';

    public function handle(): int
    {
        $this->line('# Marketplace configuration for approval');
        $this->line('');
        $this->line('## Plans (sandbox placeholders until approved)');
        $this->line('| Plan | Audience | Days | Price | Allowance |');
        $this->line('|---|---|---|---|---|');
        foreach (MarketplacePlan::orderBy('audience')->orderBy('id')->get() as $p) {
            $allow = $p->audience === 'customer' ? "{$p->reveal_limit} distinct contact reveals per period" : "{$p->listing_limit} active listings + {$p->banner_limit} active banner";
            $this->line(sprintf('| %s | %s | %d | %s %s | %s |', $p->name, $p->audience, $p->duration_days, number_format($p->price_paise / 100, 2), $p->currency, $allow));
        }
        $this->line('');
        $this->line('## Categories and fields');
        foreach (CatalogCategory::whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->get() as $c) {
            $this->line('');
            $this->line("### {$c->name} (`{$c->slug}`)");
            $this->line('| Field | Key | Type | Required | Filterable | Options |');
            $this->line('|---|---|---|---|---|---|');
            foreach ($c->activeFields()->orderBy('sort_order')->get() as $f) {
                $this->line(sprintf('| %s | %s | %s | %s | %s | %s |', $f->label, $f->key, $f->type, $f->is_required ? 'yes' : 'no', $f->is_filterable ? 'yes' : 'no', $f->options ? implode(', ', $f->options) : ''));
            }
        }

        return self::SUCCESS;
    }
}
