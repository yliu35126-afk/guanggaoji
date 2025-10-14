<?php

namespace app\admin\controller\general;

use app\common\controller\Backend;
use app\common\library\Email;
use app\common\model\Config as ConfigModel;
use think\Cache;
use think\Db;
use think\Exception;
use think\Validate;

/**
 * 系统配置
 *
 * @icon   fa fa-cogs
 * @remark 可以在此增改系统的变量和分组,也可以自定义分组和变量,如果需要删除请从数据库中删除
 */
class Config extends Backend
{

    /**
     * @var \app\common\model\Config
     */
    protected $model = null;
    protected $noNeedRight = ['index', 'check', 'rulelist', 'selectpage', 'get_fields_list'];

    public function _initialize()
    {
        parent::_initialize();
        \think\Log::info('general_config_init noNeedRight=' . json_encode($this->noNeedRight) . ' uid=' . ($this->auth ? $this->auth->id : 'null'));
        // $this->model = model('Config');
        $this->model = new ConfigModel;
        ConfigModel::event('before_write', function ($row) {
            if (isset($row['name']) && $row['name'] == 'name' && preg_match("/fast" . "admin/i", $row['value'])) {
                throw new Exception(__("Site name incorrect"));
            }
        });
    }

    /**
     * 查看
     */
    public function index()
    {
        \think\Log::info('general_config_index_enter uid=' . ($this->auth ? $this->auth->id : 'null') . ' isAddtabs=' . ($this->request->get('addtabs') ? '1' : '0'));
        // 确保微信配置分组与字段存在，并按要求自动预填默认值
        $this->ensureWechatConfigItems();
        $siteList = [];
        $groupList = ConfigModel::getGroupList();
        foreach ($groupList as $k => $v) {
            $siteList[$k]['name'] = $k;
            $siteList[$k]['title'] = $v;
            $siteList[$k]['list'] = [];
        }

        foreach ($this->model->all() as $k => $v) {
            if (!isset($siteList[$v['group']])) {
                continue;
            }
            // 隐藏不需要在页面展示的微信证书相关字段
            $hiddenNames = ['wechat_cert_path', 'wechat_key_path', 'wechat_serial_no'];
            if (in_array($v['name'], $hiddenNames)) {
                continue;
            }
            $value = $v->toArray();
            $value['title'] = __($value['title']);
            if (in_array($value['type'], ['select', 'selects', 'checkbox', 'radio'])) {
                $value['value'] = explode(',', $value['value']);
            }
            $value['content'] = json_decode($value['content'], true);
            if (in_array($value['name'], ['categorytype', 'configgroup', 'attachmentcategory'])) {
                $dictValue = (array)json_decode($value['value'], true);
                foreach ($dictValue as $index => &$item) {
                    $item = __($item);
                }
                unset($item);
                $value['value'] = json_encode($dictValue, JSON_UNESCAPED_UNICODE);
            }
            $value['tip'] = htmlspecialchars($value['tip']);
            if ($value['name'] == 'cdnurl') {
                //cdnurl不支持在线修改
                continue;
            }
            $siteList[$v['group']]['list'][] = $value;
        }
        $index = 0;
        foreach ($siteList as $k => &$v) {
            $v['active'] = !$index ? true : false;
            $index++;
        }
        $this->view->assign('siteList', $siteList);
        $this->view->assign('typeList', ConfigModel::getTypeList());
        $this->view->assign('ruleList', ConfigModel::getRegexList());
        $this->view->assign('groupList', ConfigModel::getGroupList());
        \think\Log::info('general_config_index_render uid=' . ($this->auth ? $this->auth->id : 'null') . ' groups=' . count($groupList));
        return $this->view->fetch();
    }

    /**
     * 自动创建“微信配置”分组下的常用字段，便于在系统设置中统一维护
     * 并在字段值为空时，按你的约定自动预填默认值
     */
    private function ensureWechatConfigItems()
    {
        // 计算证书默认路径（基于项目根目录）
        $root = realpath(APP_PATH . '..');
        $certPathDetected = $root . DIRECTORY_SEPARATOR . 'cert' . DIRECTORY_SEPARATOR . 'apiclient_cert.pem';
        $keyPathDetected  = $root . DIRECTORY_SEPARATOR . 'cert' . DIRECTORY_SEPARATOR . 'apiclient_key.pem';
        $certValue = is_file($certPathDetected) ? $certPathDetected : '';
        $keyValue  = is_file($keyPathDetected)  ? $keyPathDetected  : '';

        // 默认值（按你的要求）
        // 需要填写域名的统一使用 https://yiqilishi.com.cn/
        $defaultCallback = 'https://yiqilishi.com.cn/index.php/index/wechat/oauthCallbackForAdmin';
        $defaultNotify   = 'https://yiqilishi.com.cn/api/pay/notify';

        // 需要的配置项定义（分组：wechat）
        $defs = [
            // 公众号OAuth
            ['name' => 'wechat_official_appid',   'title' => '公众号AppID',           'type' => 'string',   'group' => 'wechat', 'value' => '',                    'tip' => '用于网页OAuth授权获取openid'],
            ['name' => 'wechat_official_secret',  'title' => '公众号AppSecret',       'type' => 'password', 'group' => 'wechat', 'value' => '',                    'tip' => '与AppID配套的密钥'],
            ['name' => 'wechat_oauth_callback',   'title' => 'OAuth回调地址',          'type' => 'string',   'group' => 'wechat', 'value' => $defaultCallback,      'tip' => '需与公众号后台配置的授权回调域名一致'],

            // 支付与转账
            ['name' => 'wechat_mch_id',           'title' => '商户号(MchID)',         'type' => 'string',   'group' => 'wechat', 'value' => '1726343561',         'tip' => '微信支付商户号'],
            ['name' => 'wechat_api_key',          'title' => 'API密钥(key)',          'type' => 'password', 'group' => 'wechat', 'value' => 'L20250911SuccessForever123456789', 'tip' => 'V2接口使用的API密钥'],
            ['name' => 'wechat_apiv3_key',        'title' => 'APIv3密钥',             'type' => 'password', 'group' => 'wechat', 'value' => '',                    'tip' => 'V3接口签名密钥'],
            ['name' => 'wechat_transfer_mode',    'title' => '转账模式',               'type' => 'select',   'group' => 'wechat', 'value' => 'auto_v3',             'content' => "auto_v3|自动入账\r\nconfirm_v3|需用户确认", 'tip' => '建议自动入账，或选择需用户确认的新模式'],
            ['name' => 'wechat_notify_url',       'title' => '支付回调通知URL',        'type' => 'string',   'group' => 'wechat', 'value' => $defaultNotify,        'tip' => '支付/转账通知接收地址'],
        ];

        foreach ($defs as $def) {
            // 已存在则仅在值为空时进行一次自动填充
            $existsRow = Db::name('config')->where('name', $def['name'])->find();
            if ($existsRow) {
                $curVal = isset($existsRow['value']) ? trim($existsRow['value']) : '';
                if ($curVal === '' && isset($def['value'])) {
                    try {
                        Db::name('config')->where('id', $existsRow['id'])->update(['value' => $def['value']]);
                    } catch (\Exception $e) {
                        \think\Log::warning('ensureWechatConfigItems 预填失败: ' . $def['name'] . ' - ' . $e->getMessage());
                    }
                }
                continue;
            }
            // 规范字段（新建）
            $row = [
                'name'   => $def['name'],
                'group'  => $def['group'],
                'title'  => $def['title'],
                'type'   => $def['type'],
                'value'  => isset($def['value']) ? $def['value'] : '',
                'content'=> isset($def['content']) ? $def['content'] : '',
                'rule'   => '',
                'extend' => '',
                'setting'=> json_encode([], JSON_UNESCAPED_UNICODE),
            ];
            try {
                Db::name('config')->insert($row);
            } catch (\Exception $e) {
                // 插入失败不影响页面加载，仅记录日志
                \think\Log::warning('ensureWechatConfigItems 插入失败: ' . $e->getMessage());
            }
        }

        // 确保分组里包含 wechat
        $site = \think\Config::get('site');
        if (isset($site['configgroup']) && is_array($site['configgroup']) && !isset($site['configgroup']['wechat'])) {
            $site['configgroup']['wechat'] = 'WeChat';
            // 写回到 application/extra/site.php，确保分组可见
            $siteFile = APP_PATH . 'extra' . DS . 'site.php';
            @file_put_contents($siteFile, '<?php' . "\n\nreturn " . var_export($site, true) . ";\n");

            // 同步更新到数据库中的 configgroup，避免刷新配置时被覆盖
            try {
                $row = \think\Db::name('config')->where('name', 'configgroup')->find();
                if ($row) {
                    $map = @json_decode($row['value'], true);
                    if (!is_array($map)) { $map = []; }
                    if (!isset($map['wechat'])) {
                        $map['wechat'] = 'WeChat';
                        \think\Db::name('config')->where('id', $row['id'])
                            ->update(['value' => json_encode($map, JSON_UNESCAPED_UNICODE)]);
                    }
                }
            } catch (\Exception $e) {
                \think\Log::warning('ensureWechatConfigItems 同步configgroup失败: ' . $e->getMessage());
            }
        }

        // 写回到站点配置文件，保证wechat.php可读取到最新值
        try {
            \app\common\model\Config::refreshFile();
        } catch (\Exception $e) {
            \think\Log::warning('ensureWechatConfigItems 刷新site.php失败: ' . $e->getMessage());
        }
    }

    /**
     * 添加
     */
    public function add()
    {
        if (!config('app_debug')) {
            $this->error(__('Only work at development environment'));
        }
        if ($this->request->isPost()) {
            $this->token();
            $params = $this->request->post("row/a", [], 'trim');
            if ($params) {
                foreach ($params as $k => &$v) {
                    $v = is_array($v) && $k !== 'setting' ? implode(',', $v) : $v;
                }
                if (in_array($params['type'], ['select', 'selects', 'checkbox', 'radio', 'array'])) {
                    $params['content'] = json_encode(ConfigModel::decode($params['content']), JSON_UNESCAPED_UNICODE);
                } else {
                    $params['content'] = '';
                }
                try {
                    $result = $this->model->create($params);
                } catch (Exception $e) {
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    try {
                        ConfigModel::refreshFile();
                    } catch (Exception $e) {
                        $this->error($e->getMessage());
                    }
                    $this->success();
                } else {
                    $this->error($this->model->getError());
                }
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
        return $this->view->fetch();
    }

    /**
     * 编辑
     * @param null $ids
     */
    public function edit($ids = null)
    {
        if ($this->request->isPost()) {
            $this->token();
            $row = $this->request->post("row/a", [], 'trim');
            if ($row) {
                $configList = [];
                foreach ($this->model->all() as $v) {
                    if (isset($row[$v['name']])) {
                        $value = $row[$v['name']];
                        if (is_array($value) && isset($value['field'])) {
                            $value = json_encode(ConfigModel::getArrayData($value), JSON_UNESCAPED_UNICODE);
                        } else {
                            $value = is_array($value) ? implode(',', $value) : $value;
                        }
                        $v['value'] = $value;
                        $configList[] = $v->toArray();
                    }
                }
                try {
                    $this->model->allowField(true)->saveAll($configList);
                } catch (Exception $e) {
                    $this->error($e->getMessage());
                }
                try {
                    ConfigModel::refreshFile();
                } catch (Exception $e) {
                    $this->error($e->getMessage());
                }
                $this->success();
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
    }

    /**
     * 删除
     * @param string $ids
     */
    public function del($ids = "")
    {
        if (!config('app_debug')) {
            $this->error(__('Only work at development environment'));
        }
        $name = $this->request->post('name');
        $config = ConfigModel::getByName($name);
        if ($name && $config) {
            try {
                $config->delete();
                ConfigModel::refreshFile();
            } catch (Exception $e) {
                $this->error($e->getMessage());
            }
            $this->success();
        } else {
            $this->error(__('Invalid parameters'));
        }
    }

    /**
     * 检测配置项是否存在
     * @internal
     */
    public function check()
    {
        $params = $this->request->post("row/a");
        if ($params) {
            $config = $this->model->get($params);
            if (!$config) {
                $this->success();
            } else {
                $this->error(__('Name already exist'));
            }
        } else {
            $this->error(__('Invalid parameters'));
        }
    }

    /**
     * 规则列表
     * @internal
     */
    public function rulelist()
    {
        //主键
        $primarykey = $this->request->request("keyField");
        //主键值
        $keyValue = $this->request->request("keyValue", "");

        $keyValueArr = array_filter(explode(',', $keyValue));
        $regexList = \app\common\model\Config::getRegexList();
        $list = [];
        foreach ($regexList as $k => $v) {
            if ($keyValueArr) {
                if (in_array($k, $keyValueArr)) {
                    $list[] = ['id' => $k, 'name' => $v];
                }
            } else {
                $list[] = ['id' => $k, 'name' => $v];
            }
        }
        return json(['list' => $list]);
    }

    /**
     * 发送测试邮件
     * @internal
     */
    public function emailtest()
    {
        $row = $this->request->post('row/a');
        $receiver = $this->request->post("receiver");
        if ($receiver) {
            if (!Validate::is($receiver, "email")) {
                $this->error(__('Please input correct email'));
            }
            \think\Config::set('site', array_merge(\think\Config::get('site'), $row));
            $email = new Email;
            $result = $email
                ->to($receiver)
                ->subject(__("This is a test mail", config('site.name')))
                ->message('<div style="min-height:550px; padding: 100px 55px 200px;">' . __('This is a test mail content', config('site.name')) . '</div>')
                ->send();
            if ($result) {
                $this->success();
            } else {
                $this->error($email->getError());
            }
        } else {
            $this->error(__('Invalid parameters'));
        }
    }

    public function selectpage()
    {
        $id = $this->request->get("id/d");
        $config = \app\common\model\Config::get($id);
        if (!$config) {
            $this->error(__('Invalid parameters'));
        }
        $setting = $config['setting'];
        //自定义条件
        $custom = isset($setting['conditions']) ? (array)json_decode($setting['conditions'], true) : [];
        $custom = array_filter($custom);

        $this->request->request(['showField' => $setting['field'], 'keyField' => $setting['primarykey'], 'custom' => $custom, 'searchField' => [$setting['field'], $setting['primarykey']]]);
        $this->model = \think\Db::connect()->setTable($setting['table']);
        return parent::selectpage();
    }

    /**
     * 获取表列表
     * @internal
     */
    public function get_table_list()
    {
        $tableList = [];
        $dbname = \think\Config::get('database.database');
        $tableList = \think\Db::query("SELECT `TABLE_NAME` AS `name`,`TABLE_COMMENT` AS `title` FROM `information_schema`.`TABLES` where `TABLE_SCHEMA` = '{$dbname}';");
        $this->success('', null, ['tableList' => $tableList]);
    }

    /**
     * 获取表字段列表
     * @internal
     */
    public function get_fields_list()
    {
        $table = $this->request->request('table');
        $dbname = \think\Config::get('database.database');
        //从数据库中获取表字段信息
        $sql = "SELECT `COLUMN_NAME` AS `name`,`COLUMN_COMMENT` AS `title`,`DATA_TYPE` AS `type` FROM `information_schema`.`columns` WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION";
        //加载主表的列
        $fieldList = Db::query($sql, [$dbname, $table]);
        $this->success("", null, ['fieldList' => $fieldList]);
    }
}
