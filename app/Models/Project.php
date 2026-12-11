<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    public const DEFAULT_SLUG = 'default-primary-site';

    protected $fillable = [
        'name',
        'slug',
        'client_name',
        'brand_name',
        'brand_aliases',
        'owned_domains',
        'description',
        'status',
        'is_default',
        'created_by_admin_id',
    ];

    protected $attributes = [
        'status' => self::STATUS_ACTIVE,
        'is_default' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'created_by_admin_id' => 'integer',
            'brand_aliases' => 'array',
            'owned_domains' => 'array',
        ];
    }

    /**
     * AI 可见性分析使用的品牌别名：显式配置优先，其次品牌名，最后回退项目名与客户名。
     *
     * @return list<string>
     */
    public function brandAliasList(): array
    {
        $aliases = [];
        foreach ([$this->brand_name, $this->name, $this->client_name] as $candidate) {
            $candidate = trim((string) ($candidate ?? ''));
            if ($candidate !== '' && mb_strlen($candidate) >= 2) {
                $aliases[] = $candidate;
            }
        }
        foreach ((array) ($this->brand_aliases ?? []) as $extra) {
            $extra = trim((string) $extra);
            if ($extra !== '' && mb_strlen($extra) >= 2) {
                $aliases[] = $extra;
            }
        }

        $seen = [];
        $unique = [];
        foreach ($aliases as $alias) {
            $key = mb_strtolower($alias);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $alias;
            }
        }

        return $unique;
    }

    /**
     * AI 可见性分析使用的自有域名：显式配置优先，回退站点绑定的域名。
     *
     * @return list<string>
     */
    public function ownedDomainList(): array
    {
        $hosts = [];
        foreach ((array) ($this->owned_domains ?? []) as $domain) {
            $domain = strtolower(rtrim(trim((string) $domain), '.'));
            if ($domain !== '' && ! in_array($domain, $hosts, true)) {
                $hosts[] = $domain;
            }
        }

        if ($hosts !== []) {
            return $hosts;
        }

        foreach ($this->siteBindings as $binding) {
            $candidate = null;
            if ($binding->binding_type === ProjectSiteBinding::TYPE_HOSTED_SITE
                && $binding->hostedSiteProfile !== null) {
                $candidate = (string) $binding->hostedSiteProfile->hostname;
            } elseif ($binding->binding_type === ProjectSiteBinding::TYPE_DISTRIBUTION_CHANNEL
                && $binding->channel !== null) {
                $candidate = (string) ($binding->channel->domain ?? '');
            }
            $candidate = strtolower(rtrim(trim($candidate), '.'));
            if ($candidate !== '' && ! in_array($candidate, $hosts, true)) {
                $hosts[] = $candidate;
            }
        }

        return $hosts;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }

    public function siteBindings(): HasMany
    {
        return $this->hasMany(ProjectSiteBinding::class)->orderByDesc('is_primary_binding')->orderBy('id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(Admin::class, 'project_members')
            ->withPivot(['can_export_leads', 'assigned_by_admin_id'])
            ->withTimestamps();
    }

    public function bindsPrimarySite(): bool
    {
        if ($this->relationLoaded('siteBindings')) {
            return $this->siteBindings->contains(
                static fn (ProjectSiteBinding $binding): bool => $binding->binding_type === ProjectSiteBinding::TYPE_PRIMARY
            );
        }

        return $this->siteBindings()
            ->where('binding_type', ProjectSiteBinding::TYPE_PRIMARY)
            ->exists();
    }

    /** @return list<int> */
    public function hostedSiteProfileIds(): array
    {
        $bindings = $this->relationLoaded('siteBindings')
            ? $this->siteBindings
            : $this->siteBindings()->get(['hosted_site_profile_id']);

        return $bindings
            ->pluck('hosted_site_profile_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<int> */
    public function distributionChannelIds(): array
    {
        $bindings = $this->relationLoaded('siteBindings')
            ? $this->siteBindings
            : $this->siteBindings()->get(['distribution_channel_id']);

        return $bindings
            ->pluck('distribution_channel_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** @return list<string> */
    public function siteKeys(): array
    {
        $keys = [];
        if ($this->bindsPrimarySite()) {
            $keys[] = 'primary';
        }
        foreach ($this->hostedSiteProfileIds() as $profileId) {
            $keys[] = 'hosted:'.$profileId;
        }

        return array_values(array_unique($keys));
    }

    public function primarySiteSummary(): array
    {
        $bindings = $this->relationLoaded('siteBindings')
            ? $this->siteBindings
            : $this->siteBindings()->with(['channel', 'hostedSiteProfile'])->get();

        $primaryBinding = $bindings->firstWhere('is_primary_binding', true) ?? $bindings->first();
        if (! $primaryBinding instanceof ProjectSiteBinding) {
            return [
                'type' => 'unbound',
                'label' => __('admin.projects.binding_unbound'),
                'url' => null,
            ];
        }

        if ($primaryBinding->binding_type === ProjectSiteBinding::TYPE_PRIMARY) {
            $siteUrl = rtrim((string) config('geoflow.site_url', config('app.url')), '/');

            return [
                'type' => ProjectSiteBinding::TYPE_PRIMARY,
                'label' => parse_url($siteUrl, PHP_URL_HOST) ?: $siteUrl,
                'url' => $siteUrl,
            ];
        }

        if ($primaryBinding->binding_type === ProjectSiteBinding::TYPE_HOSTED_SITE && $primaryBinding->hostedSiteProfile instanceof HostedSiteProfile) {
            $hostname = (string) $primaryBinding->hostedSiteProfile->hostname;
            $scheme = (string) (parse_url((string) config('app.url', 'https://localhost'), PHP_URL_SCHEME) ?: 'https');

            return [
                'type' => ProjectSiteBinding::TYPE_HOSTED_SITE,
                'label' => $hostname,
                'url' => $hostname !== '' ? $scheme.'://'.$hostname : null,
            ];
        }

        $channel = $primaryBinding->channel;

        return [
            'type' => ProjectSiteBinding::TYPE_DISTRIBUTION_CHANNEL,
            'label' => (string) ($channel?->domain ?: $channel?->name ?: __('admin.projects.binding_channel')),
            'url' => $channel?->endpoint_url ?: null,
        ];
    }
}
