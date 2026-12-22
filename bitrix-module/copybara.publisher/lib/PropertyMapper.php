<?php
namespace Copybara\Publisher;

class PropertyMapper
{
    /** @var array code => numeric id */
    private $map;

    public function __construct(array $codeToId)
    {
        $this->map = [];
        foreach ($codeToId as $code => $id) {
            $code = strtoupper(trim((string) $code));
            if ($code !== '' && (int) $id > 0) {
                $this->map[$code] = (int) $id;
            }
        }
    }

    public function idFor($code)
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }
        return isset($this->map[$code]) ? $this->map[$code] : null;
    }

    /**
     * Convert symbolic PROPERTY values to numeric IDs so site handlers still fire.
     *
     * @return array numericId => value
     */
    public function mapValues(array $symbolic)
    {
        $out = [];
        foreach ($symbolic as $code => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $id = $this->idFor($code);
            if ($id === null) {
                continue;
            }
            $out[$id] = $value;
        }
        return $out;
    }
}
