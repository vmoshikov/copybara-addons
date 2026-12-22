<?php
namespace Copybara\Publisher\Bitrix;

class ArticleMapTable extends \Bitrix\Main\ORM\Data\DataManager
{
    public static function getTableName()
    {
        return 'b_copybara_articles';
    }

    public static function getMap()
    {
        return [
            new \Bitrix\Main\ORM\Fields\IntegerField('ID', ['primary' => true, 'autocomplete' => true]),
            new \Bitrix\Main\ORM\Fields\StringField('CLIENT_ID', ['required' => true]),
            new \Bitrix\Main\ORM\Fields\StringField('EXTERNAL_ID', ['required' => true]),
            new \Bitrix\Main\ORM\Fields\IntegerField('IBLOCK_ID', ['required' => true]),
            new \Bitrix\Main\ORM\Fields\IntegerField('ELEMENT_ID', ['required' => true]),
            new \Bitrix\Main\ORM\Fields\StringField('PAYLOAD_HASH', ['required' => true]),
            new \Bitrix\Main\ORM\Fields\StringField('STATUS', ['required' => true]),
            new \Bitrix\Main\ORM\Fields\DatetimeField('CREATED_AT'),
            new \Bitrix\Main\ORM\Fields\DatetimeField('UPDATED_AT'),
        ];
    }
}
