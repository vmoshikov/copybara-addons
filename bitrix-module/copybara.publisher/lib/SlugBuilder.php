<?php
namespace Copybara\Publisher;

class SlugBuilder
{
    private static $translit = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];

    public static function slugify($value)
    {
        $s = mb_strtolower(trim((string) $value), 'UTF-8');
        $out = '';
        $len = mb_strlen($s, 'UTF-8');
        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($s, $i, 1, 'UTF-8');
            if (isset(self::$translit[$ch])) {
                $out .= self::$translit[$ch];
            } elseif (preg_match('/[a-z0-9]/', $ch)) {
                $out .= $ch;
            } elseif ($ch === ' ' || $ch === '-' || $ch === '_') {
                $out .= '-';
            }
        }
        $out = preg_replace('/-+/', '-', $out);
        $out = trim((string) $out, '-');
        return $out !== '' ? $out : 'post';
    }

    /**
     * CODE = <section_code>_YYYY_MM_DD_<slug>
     */
    public static function build($sectionCode, $slug, $publishAt = null)
    {
        $section = self::slugify($sectionCode !== '' && $sectionCode !== null ? $sectionCode : 'section');
        $normalized = self::slugify($slug);
        $ts = time();
        if (is_string($publishAt) && trim($publishAt) !== '') {
            $parsed = strtotime($publishAt);
            if ($parsed !== false) {
                $ts = $parsed;
            }
        }
        $date = gmdate('Y_m_d', $ts);
        $prefix = $section . '_' . $date . '_';
        if (strpos($normalized, $prefix) === 0) {
            return $normalized;
        }
        return $prefix . $normalized;
    }
}
