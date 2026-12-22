<?php
namespace Copybara\Publisher;

/**
 * Suggests which iblock and properties Copybara should use on a given site.
 */
class MappingSuggester
{
    public static function suggest(array $iblocks)
    {
        $best = null;
        $bestScore = -1;
        foreach ($iblocks as $iblock) {
            if (!is_array($iblock)) {
                continue;
            }
            $score = self::iblockScore($iblock);
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $iblock;
            }
        }
        if (!$best) {
            return [
                'iblock_id' => 0,
                'section_mode' => 'sections',
                'section_property' => '',
                'lead_property' => '',
                'cover_property' => '',
                'tags_property' => '',
                'author_property' => '',
                'type_property' => '',
                'reasons' => [],
            ];
        }
        return self::mappingFor($best);
    }

    public static function mappingFor(array $iblock)
    {
        $properties = isset($iblock['properties']) && is_array($iblock['properties']) ? $iblock['properties'] : [];
        $sectionProperty = self::pickProperty($properties, ['RUBRIKA', 'RUBRIC', 'SECTION', 'CATEGORY', 'RAZDEL'], ['рубрик', 'раздел', 'категор']);
        $sectionCount = isset($iblock['section_count']) ? (int) $iblock['section_count'] : 0;
        $sectionMode = 'sections';
        if ($sectionProperty !== '' && $sectionCount === 0) {
            $sectionMode = 'property';
        } elseif ($sectionProperty !== '' && self::looksLikeRubric($sectionProperty)) {
            $sectionMode = 'property';
        }

        $lead = self::pickProperty($properties, ['SUBTITLE', 'LEAD', 'ANONS', 'PREVIEW'], ['лид', 'подзаг', 'анонс']);
        $cover = self::pickProperty($properties, ['IMAGES', 'IMAGE', 'COVER', 'PICTURE', 'PHOTO'], ['облож', 'картин', 'изображ', 'фото']);
        $tags = self::pickProperty($properties, ['TAGS', 'TAG'], ['тег']);
        $author = self::pickProperty($properties, ['AUTHOR', 'AVTOR', 'USER'], ['автор']);
        $type = self::pickProperty($properties, ['TYPE', 'TIP', 'KIND'], ['тип']);

        $reasons = [];
        $reasons[] = 'Инфоблок «' . (isset($iblock['name']) ? $iblock['name'] : $iblock['id']) . '»';
        if ($sectionMode === 'property') {
            $reasons[] = 'Рубрика в свойстве ' . $sectionProperty;
        } else {
            $reasons[] = 'Стандартные разделы инфоблока';
        }

        return [
            'iblock_id' => (int) $iblock['id'],
            'section_mode' => $sectionMode,
            'section_property' => $sectionMode === 'property' ? $sectionProperty : '',
            'lead_property' => $lead,
            'cover_property' => $cover,
            'tags_property' => $tags,
            'author_property' => $author,
            'type_property' => $type,
            'reasons' => $reasons,
        ];
    }

    private static function iblockScore(array $iblock)
    {
        $hay = self::norm(
            (isset($iblock['code']) ? $iblock['code'] : '') . ' ' .
            (isset($iblock['name']) ? $iblock['name'] : '') . ' ' .
            (isset($iblock['type']) ? $iblock['type'] : '')
        );
        $score = 0;
        foreach (['news', 'novost', 'blog', 'article', 'stat', 'контент', 'content'] as $needle) {
            if (strpos($hay, $needle) !== false) {
                $score += 4;
            }
        }
        $properties = isset($iblock['properties']) && is_array($iblock['properties']) ? $iblock['properties'] : [];
        if (self::pickProperty($properties, ['RUBRIKA', 'RUBRIC'], ['рубрик']) !== '') {
            $score += 3;
        }
        if (!empty($iblock['section_count'])) {
            $score += 2;
        }
        if (self::pickProperty($properties, ['SUBTITLE', 'LEAD'], ['лид']) !== '') {
            $score += 1;
        }
        return $score;
    }

    private static function pickProperty(array $properties, array $codes, array $nameNeedles)
    {
        foreach ($properties as $property) {
            $code = strtoupper(trim((string) (isset($property['code']) ? $property['code'] : '')));
            if ($code !== '' && in_array($code, $codes, true)) {
                return $code;
            }
        }
        foreach ($properties as $property) {
            $name = self::norm(isset($property['name']) ? $property['name'] : '');
            $code = strtoupper(trim((string) (isset($property['code']) ? $property['code'] : '')));
            foreach ($nameNeedles as $needle) {
                if ($code !== '' && strpos($name, self::norm($needle)) !== false) {
                    return $code;
                }
            }
        }
        return '';
    }

    private static function looksLikeRubric($code)
    {
        $code = strtoupper((string) $code);
        return in_array($code, ['RUBRIKA', 'RUBRIC', 'CATEGORY'], true);
    }

    private static function norm($value)
    {
        $value = mb_strtolower(trim((string) $value), 'UTF-8');
        return $value;
    }
}
