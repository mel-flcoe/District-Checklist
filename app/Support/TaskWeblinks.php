<?php

namespace App\Support;

use App\Models\TaskDefinition;

/**
 * Normalizes and presents the two fixed weblink slots on a task definition.
 */
class TaskWeblinks
{
    public const DEFAULT_LINK_TEXT = 'Open resource';

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     weblink1_name: ?string,
     *     weblink1_url: ?string,
     *     weblink2_name: ?string,
     *     weblink2_url: ?string
     * }
     */
    public static function normalizeInput(array $data): array
    {
        $slots = [];

        foreach ([1, 2] as $n) {
            $nameKey = "weblink{$n}_name";
            $urlKey = "weblink{$n}_url";
            $url = HttpsUrl::normalize(isset($data[$urlKey]) ? (string) $data[$urlKey] : null);
            $name = isset($data[$nameKey]) ? trim((string) $data[$nameKey]) : '';
            $name = $name === '' ? null : mb_substr($name, 0, 200);

            $slots[$nameKey] = $url === null ? null : $name;
            $slots[$urlKey] = $url;
        }

        return $slots;
    }

    /**
     * Renderable weblinks (URL present only). Empty name becomes "Open resource".
     *
     * @return list<array{name: string, url: string, slot: int}>
     */
    public static function forDisplay(?TaskDefinition $definition): array
    {
        if (! $definition) {
            return [];
        }

        $links = [];

        foreach ([1, 2] as $n) {
            $url = HttpsUrl::normalize($definition->{"weblink{$n}_url"});
            if ($url === null || ! HttpsUrl::isValid($url)) {
                continue;
            }

            $name = trim((string) ($definition->{"weblink{$n}_name"} ?? ''));
            $links[] = [
                'slot' => $n,
                'name' => $name !== '' ? $name : self::DEFAULT_LINK_TEXT,
                'url' => $url,
            ];
        }

        return $links;
    }
}
