<?php

namespace app\admin\model;

use think\Cache;
use think\Model;

class AuthRule extends Model
{

    // 开启自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';
    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    // 数据自动完成字段
    protected $insert = ['py', 'pinyin'];
    protected $update = ['py', 'pinyin'];
    // 拼音对象
    protected static $pinyin = null;

    protected static function init()
    {
        self::$pinyin = new \Overtrue\Pinyin\Pinyin('Overtrue\Pinyin\MemoryFileDictLoader');

        self::beforeWrite(function ($row) {
            if (isset($_POST['row']) && is_array($_POST['row']) && isset($_POST['row']['condition'])) {
                $originRow = $_POST['row'];
                $row['condition'] = $originRow['condition'] ?? '';
            }
        });
        self::afterWrite(function ($row) {
            Cache::rm('__menu__');
        });
    }

    public function getTitleAttr($value, $data)
    {
        return __($value);
    }

    public function setTitleAttr($value, $data)
    {
        // 统一截断到50字符，避免写入时超出varchar(50)
        $title = isset($value) ? $value : ($data['title'] ?? '');
        $title = __($title);
        return mb_substr($title, 0, 50);
    }

    public function getMenutypeList()
    {
        return ['addtabs' => __('Addtabs'), 'dialog' => __('Dialog'), 'ajax' => __('Ajax'), 'blank' => __('Blank')];
    }

    public function setPyAttr($value, $data)
    {
        if (isset($data['title']) && $data['title']) {
            // 防止数据库py字段长度溢出，截断到安全长度（50）
            $abbr = self::$pinyin->abbr(__($data['title']));
            // 数据库py字段为varchar(30)，截断以避免溢出
            return mb_substr($abbr, 0, 30);
        }
        return '';
    }

    public function setPinyinAttr($value, $data)
    {
        if (isset($data['title']) && $data['title']) {
            $pinyin = self::$pinyin->permalink(__($data['title']), '');
            // 数据库pinyin字段为varchar(100)，截断以避免溢出
            return mb_substr($pinyin, 0, 100);
        }
        return '';
    }
}
