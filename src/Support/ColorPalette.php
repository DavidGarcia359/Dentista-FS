<?php

declare(strict_types=1);

namespace Dental\Support;

/**
 * Paleta centralizada y accesible (modo claro y oscuro) para diferenciar
 * visualmente estados de cita, dentistas y sillones en toda la agenda.
 */
final class ColorPalette
{
    /** @var array<string, array{label: string, dot: string, accent: string, card: string, badge: string}> */
    public const STATUSES = [
        'scheduled' => [
            'label' => 'Programada',
            'dot' => '#6366F1',
            'accent' => '#4F46E5',
            'card' => 'border-indigo-500 bg-indigo-50/95 text-indigo-950 dark:border-indigo-400 dark:bg-indigo-950/65 dark:text-indigo-100',
            'badge' => 'border border-indigo-300 bg-indigo-100 text-indigo-800 dark:border-indigo-400/40 dark:bg-indigo-500/20 dark:text-indigo-200',
        ],
        'confirmed' => [
            'label' => 'Confirmada',
            'dot' => '#0EA5E9',
            'accent' => '#0284C7',
            'card' => 'border-sky-500 bg-sky-50/95 text-sky-950 dark:border-sky-400 dark:bg-sky-950/65 dark:text-sky-100',
            'badge' => 'border border-sky-300 bg-sky-100 text-sky-800 dark:border-sky-400/40 dark:bg-sky-500/20 dark:text-sky-200',
        ],
        'in_attention' => [
            'label' => 'En atención',
            'dot' => '#F59E0B',
            'accent' => '#D97706',
            'card' => 'border-amber-500 bg-amber-50/95 text-amber-950 dark:border-amber-400 dark:bg-amber-950/55 dark:text-amber-100',
            'badge' => 'border border-amber-400 bg-amber-100 text-amber-900 dark:border-amber-400/45 dark:bg-amber-500/20 dark:text-amber-200',
        ],
        'completed' => [
            'label' => 'Completada',
            'dot' => '#10B981',
            'accent' => '#059669',
            'card' => 'border-emerald-500 bg-emerald-50/95 text-emerald-950 dark:border-emerald-400 dark:bg-emerald-950/55 dark:text-emerald-100',
            'badge' => 'border border-emerald-400 bg-emerald-100 text-emerald-800 dark:border-emerald-400/45 dark:bg-emerald-500/20 dark:text-emerald-200',
        ],
        'rescheduled' => [
            'label' => 'Reprogramada',
            'dot' => '#A855F7',
            'accent' => '#9333EA',
            'card' => 'border-purple-500 bg-purple-50/95 text-purple-950 dark:border-purple-400 dark:bg-purple-950/55 dark:text-purple-100',
            'badge' => 'border border-purple-300 bg-purple-100 text-purple-800 dark:border-purple-400/40 dark:bg-purple-500/20 dark:text-purple-200',
        ],
        'cancelled' => [
            'label' => 'Cancelada',
            'dot' => '#EF4444',
            'accent' => '#DC2626',
            'card' => 'border-red-500 bg-red-50/95 text-red-950 dark:border-red-400 dark:bg-red-950/55 dark:text-red-100',
            'badge' => 'border border-red-300 bg-red-100 text-red-800 dark:border-red-400/40 dark:bg-red-500/20 dark:text-red-200',
        ],
        'no_show' => [
            'label' => 'No asistió',
            'dot' => '#64748B',
            'accent' => '#475569',
            'card' => 'border-slate-500 bg-slate-100 text-slate-900 dark:border-slate-400 dark:bg-slate-800/75 dark:text-slate-200',
            'badge' => 'border border-slate-300 bg-slate-200 text-slate-700 dark:border-slate-400/40 dark:bg-slate-500/25 dark:text-slate-300',
        ],
    ];

    /** @var array<string, array{key: string, label: string, dot: string, badge: string, headerBorder: string}> */
    public const PROVIDER_PRESETS = [
        'blue' => [
            'key' => 'blue',
            'label' => 'Azul zafiro',
            'dot' => '#3B82F6',
            'badge' => 'border border-blue-300 bg-blue-100 text-blue-900 dark:border-blue-400/40 dark:bg-blue-500/20 dark:text-blue-200',
            'headerBorder' => '#3B82F6',
        ],
        'teal' => [
            'key' => 'teal',
            'label' => 'Turquesa',
            'dot' => '#14B8A6',
            'badge' => 'border border-teal-300 bg-teal-100 text-teal-900 dark:border-teal-400/40 dark:bg-teal-500/20 dark:text-teal-200',
            'headerBorder' => '#14B8A6',
        ],
        'pink' => [
            'key' => 'pink',
            'label' => 'Rosa',
            'dot' => '#EC4899',
            'badge' => 'border border-pink-300 bg-pink-100 text-pink-900 dark:border-pink-400/40 dark:bg-pink-500/20 dark:text-pink-200',
            'headerBorder' => '#EC4899',
        ],
        'violet' => [
            'key' => 'violet',
            'label' => 'Violeta',
            'dot' => '#8B5CF6',
            'badge' => 'border border-violet-300 bg-violet-100 text-violet-900 dark:border-violet-400/40 dark:bg-violet-500/20 dark:text-violet-200',
            'headerBorder' => '#8B5CF6',
        ],
        'orange' => [
            'key' => 'orange',
            'label' => 'Naranja',
            'dot' => '#F97316',
            'badge' => 'border border-orange-300 bg-orange-100 text-orange-900 dark:border-orange-400/40 dark:bg-orange-500/20 dark:text-orange-200',
            'headerBorder' => '#F97316',
        ],
        'lime' => [
            'key' => 'lime',
            'label' => 'Lima',
            'dot' => '#84CC16',
            'badge' => 'border border-lime-400 bg-lime-100 text-lime-900 dark:border-lime-400/40 dark:bg-lime-500/20 dark:text-lime-200',
            'headerBorder' => '#84CC16',
        ],
        'cyan' => [
            'key' => 'cyan',
            'label' => 'Cian',
            'dot' => '#06B6D4',
            'badge' => 'border border-cyan-300 bg-cyan-100 text-cyan-900 dark:border-cyan-400/40 dark:bg-cyan-500/20 dark:text-cyan-200',
            'headerBorder' => '#06B6D4',
        ],
        'rose' => [
            'key' => 'rose',
            'label' => 'Carmesí',
            'dot' => '#F43F5E',
            'badge' => 'border border-rose-300 bg-rose-100 text-rose-900 dark:border-rose-400/40 dark:bg-rose-500/20 dark:text-rose-200',
            'headerBorder' => '#F43F5E',
        ],
    ];

    /** @var array<string, array{key: string, label: string, dot: string, badge: string, cardPill: string}> */
    public const CHAIR_PRESETS = [
        'amber' => [
            'key' => 'amber',
            'label' => 'Ámbar dorado',
            'dot' => '#D97706',
            'badge' => 'border border-amber-300 bg-amber-100 text-amber-900 dark:border-amber-400/40 dark:bg-amber-500/20 dark:text-amber-200',
            'cardPill' => 'bg-amber-500/15 text-amber-900 ring-1 ring-amber-500/40 dark:bg-amber-400/20 dark:text-amber-200 dark:ring-amber-400/40',
        ],
        'cyan' => [
            'key' => 'cyan',
            'label' => 'Cian agua',
            'dot' => '#0891B2',
            'badge' => 'border border-cyan-300 bg-cyan-100 text-cyan-900 dark:border-cyan-400/40 dark:bg-cyan-500/20 dark:text-cyan-200',
            'cardPill' => 'bg-cyan-500/15 text-cyan-900 ring-1 ring-cyan-500/40 dark:bg-cyan-400/20 dark:text-cyan-200 dark:ring-cyan-400/40',
        ],
        'emerald' => [
            'key' => 'emerald',
            'label' => 'Esmeralda',
            'dot' => '#059669',
            'badge' => 'border border-emerald-300 bg-emerald-100 text-emerald-900 dark:border-emerald-400/40 dark:bg-emerald-500/20 dark:text-emerald-200',
            'cardPill' => 'bg-emerald-500/15 text-emerald-900 ring-1 ring-emerald-500/40 dark:bg-emerald-400/20 dark:text-emerald-200 dark:ring-emerald-400/40',
        ],
        'fuchsia' => [
            'key' => 'fuchsia',
            'label' => 'Fucsia',
            'dot' => '#C026D3',
            'badge' => 'border border-fuchsia-300 bg-fuchsia-100 text-fuchsia-900 dark:border-fuchsia-400/40 dark:bg-fuchsia-500/20 dark:text-fuchsia-200',
            'cardPill' => 'bg-fuchsia-500/15 text-fuchsia-900 ring-1 ring-fuchsia-500/40 dark:bg-fuchsia-400/20 dark:text-fuchsia-200 dark:ring-fuchsia-400/40',
        ],
        'orange' => [
            'key' => 'orange',
            'label' => 'Coral',
            'dot' => '#EA580C',
            'badge' => 'border border-orange-300 bg-orange-100 text-orange-900 dark:border-orange-400/40 dark:bg-orange-500/20 dark:text-orange-200',
            'cardPill' => 'bg-orange-500/15 text-orange-900 ring-1 ring-orange-500/40 dark:bg-orange-400/20 dark:text-orange-200 dark:ring-orange-400/40',
        ],
        'indigo' => [
            'key' => 'indigo',
            'label' => 'Índigo',
            'dot' => '#4F46E5',
            'badge' => 'border border-indigo-300 bg-indigo-100 text-indigo-900 dark:border-indigo-400/40 dark:bg-indigo-500/20 dark:text-indigo-200',
            'cardPill' => 'bg-indigo-500/15 text-indigo-900 ring-1 ring-indigo-500/40 dark:bg-indigo-400/20 dark:text-indigo-200 dark:ring-indigo-400/40',
        ],
    ];

    /** @return array{label: string, dot: string, accent: string, card: string, badge: string} */
    public static function status(string $status): array
    {
        return self::STATUSES[$status] ?? self::STATUSES['scheduled'];
    }

    /**
     * Color determinista (o personalizado desde settings) para un dentista.
     *
     * @param array<int, string> $customMap mapa [provider_id => colorKey]
     * @return array{key: string, label: string, dot: string, badge: string, headerBorder: string}
     */
    public static function provider(int $providerId, array $customMap = []): array
    {
        $custom = $customMap[$providerId] ?? null;

        if ($custom !== null && isset(self::PROVIDER_PRESETS[$custom])) {
            return self::PROVIDER_PRESETS[$custom];
        }

        $keys = array_keys(self::PROVIDER_PRESETS);
        $idx = $providerId > 0 ? (($providerId - 1) % count($keys)) : 0;

        return self::PROVIDER_PRESETS[$keys[$idx]];
    }

    /**
     * Color determinista (o personalizado desde settings) para un sillón.
     *
     * @param array<int, string> $customMap mapa [chair_id => colorKey]
     * @return array{key: string, label: string, dot: string, badge: string, cardPill: string}
     */
    public static function chair(int $chairId, array $customMap = []): array
    {
        $custom = $customMap[$chairId] ?? null;

        if ($custom !== null && isset(self::CHAIR_PRESETS[$custom])) {
            return self::CHAIR_PRESETS[$custom];
        }

        $keys = array_keys(self::CHAIR_PRESETS);
        $idx = $chairId > 0 ? (($chairId - 1) % count($keys)) : 0;

        return self::CHAIR_PRESETS[$keys[$idx]];
    }

    /**
     * Decodifica un mapa JSON { "1": "teal", "2": "pink" } guardado en settings.
     *
     * @return array<int, string>
     */
    public static function parseColorMap(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $k => $v) {
            $id = (int) $k;
            if ($id > 0 && is_string($v) && $v !== '') {
                $out[$id] = $v;
            }
        }

        return $out;
    }

    /** @param array<int, string> $map */
    public static function encodeColorMap(array $map): string
    {
        $clean = [];
        foreach ($map as $id => $key) {
            if ((int) $id > 0 && is_string($key) && $key !== '') {
                $clean[(string) ((int) $id)] = $key;
            }
        }

        return (string) json_encode($clean, JSON_UNESCAPED_UNICODE);
    }
}
