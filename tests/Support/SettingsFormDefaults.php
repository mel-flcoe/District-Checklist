<?php

namespace Tests\Support;

trait SettingsFormDefaults
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function settingsFormPayload(array $overrides = []): array
    {
        return array_merge([
            'application_name' => 'District Checklist',
            'school_district_term' => 'School district',
            'organization_name' => 'District Checklist',
            'digest_send_time' => '07:00',
            'materialize_time' => '05:15',
            'digest_timezone' => 'America/New_York',
        ], $overrides);
    }
}
