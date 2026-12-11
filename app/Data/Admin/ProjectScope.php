<?php

namespace App\Data\Admin;

use App\Models\Project;
use Illuminate\Support\Collection;

final class ProjectScope
{
    /**
     * @param  list<int>  $projectIds
     * @param  list<int>  $hostedSiteProfileIds
     * @param  list<int>  $distributionChannelIds
     * @param  list<string>  $siteKeys
     * @param  Collection<int, Project>  $availableProjects
     */
    public function __construct(
        public readonly bool $isUnrestrictedAll,
        public readonly bool $isEmpty,
        public readonly ?Project $selectedProject,
        public readonly array $projectIds,
        public readonly bool $includesPrimarySite,
        public readonly array $hostedSiteProfileIds,
        public readonly array $distributionChannelIds,
        public readonly array $siteKeys,
        public readonly Collection $availableProjects,
        public readonly bool $canSelectAllOption,
        public readonly bool $canExportLeads = true,
    ) {}

    /**
     * 选中项目的品牌别名（AI 可见性分析用）。无选中项目或未配置时返回空列表，
     * 由分析服务回退全局配置。
     *
     * @return list<string>
     */
    public function brandAliases(): array
    {
        return $this->selectedProject instanceof Project
            ? $this->selectedProject->brandAliasList()
            : [];
    }

    /**
     * 选中项目的自有域名（AI 可见性分析用）。无选中项目时返回空列表。
     *
     * @return list<string>
     */
    public function ownedDomains(): array
    {
        return $this->selectedProject instanceof Project
            ? $this->selectedProject->ownedDomainList()
            : [];
    }

    public static function unrestrictedAll(Collection $availableProjects): self
    {
        $projectIds = [];
        $includesPrimary = false;
        $hostedIds = [];
        $channelIds = [];
        $siteKeys = [];

        foreach ($availableProjects as $project) {
            if (! $project instanceof Project) {
                continue;
            }
            $projectIds[] = (int) $project->id;
            if ($project->bindsPrimarySite()) {
                $includesPrimary = true;
            }
            $hostedIds = array_merge($hostedIds, $project->hostedSiteProfileIds());
            $channelIds = array_merge($channelIds, $project->distributionChannelIds());
            $siteKeys = array_merge($siteKeys, $project->siteKeys());
        }

        return new self(
            isUnrestrictedAll: true,
            isEmpty: false,
            selectedProject: null,
            projectIds: array_values(array_unique($projectIds)),
            includesPrimarySite: $includesPrimary,
            hostedSiteProfileIds: array_values(array_unique($hostedIds)),
            distributionChannelIds: array_values(array_unique($channelIds)),
            siteKeys: array_values(array_unique($siteKeys)),
            availableProjects: $availableProjects,
            canSelectAllOption: true,
            canExportLeads: true,
        );
    }

    public static function empty(Collection $availableProjects, bool $canSelectAllOption = false): self
    {
        return new self(
            isUnrestrictedAll: false,
            isEmpty: true,
            selectedProject: null,
            projectIds: [],
            includesPrimarySite: false,
            hostedSiteProfileIds: [],
            distributionChannelIds: [],
            siteKeys: [],
            availableProjects: $availableProjects,
            canSelectAllOption: $canSelectAllOption,
            canExportLeads: false,
        );
    }

    public function selectedProjectId(): ?int
    {
        return $this->selectedProject instanceof Project ? (int) $this->selectedProject->id : null;
    }

    public function shouldFilterQueries(): bool
    {
        return ! $this->isUnrestrictedAll;
    }

    public function queryParamValue(): string
    {
        return $this->selectedProject instanceof Project
            ? (string) $this->selectedProject->id
            : 'all';
    }
}
