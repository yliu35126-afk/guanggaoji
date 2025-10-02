<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;
use think\exception\PDOException;
use think\exception\ValidateException;
use Exception;
use app\admin\service\AgentService;

/**
 * 代理管理
 *
 * @icon fa fa-users
 */
class Agent extends Backend
{
    // 免登录接口合并为一个属性，避免重复定义导致 500
    protected $noNeedLogin = ['getCharset', 'getAreaStats', 'region', 'getProvinceList', 'getCities', 'getDistricts'];
    /**
     * Agent模型对象
     * @var \app\admin\model\Agent
     */
    protected $model = null;

    /**
     * 布局模板
     */
    protected $layout = 'default';

    // 放行无需鉴权/登录的接口（只读地区数据用于下拉级联）
    // protected $noNeedLogin = ['region', 'getProvinceList', 'getCities', 'getDistricts'];
    protected $noNeedRight = ['getProvinceList', 'getCities', 'getDistricts', 'getAreaStats', 'getCharset'];

    public function _initialize()
    {
        parent::_initialize();
        $this->model = model('Agent');
    }

    /**
     * 查看
     */
    public function index()
    {
        //当前是否为关联查询
        $this->relationSearch = false;
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if (false === $this->request->isAjax()) {
            return $this->view->fetch();
        }
        if ($this->request->request('keyField')) {
            return $this->selectpage();
        }
        [$where, $sort, $order, $offset, $limit] = $this->buildparams();
        $list = $this->model
            ->where($where)
            ->order($sort, $order)
            ->paginate($limit);
        $result = ["total" => $list->total(), "rows" => $list->items()];

        // 为每个代理追加设备数量字段（根据代理类型匹配设备表字段）
        foreach ($result['rows'] as &$row) {
            try {
                $agentType = is_array($row) ? ($row['agent_type'] ?? '') : (isset($row->agent_type) ? $row->agent_type : '');
                $adminId   = is_array($row) ? ($row['admin_id'] ?? 0) : (isset($row->admin_id) ? $row->admin_id : 0);
                $deviceCount = 0;

                if ($adminId) {
                    switch ($agentType) {
                        case 'province':
                            $deviceCount = Db::name('device')->where('sheng_daili_id', $adminId)->count();
                            break;
                        case 'city':
                            $deviceCount = Db::name('device')->where('shi_daili_id', $adminId)->count();
                            break;
                        case 'district':
                            $deviceCount = Db::name('device')->where('quxian_daili_id', $adminId)->count();
                            break;
                        default:
                            $deviceCount = 0;
                            break;
                    }
                }

                if (is_array($row)) {
                    $row['device_count'] = $deviceCount;
                } else {
                    $row->device_count = $deviceCount;
                }
            } catch (\Exception $e) {
                // 若统计失败则默认为0，避免影响列表加载
                if (is_array($row)) {
                    $row['device_count'] = 0;
                } else {
                    $row->device_count = 0;
                }
            }
        }
        return json($result);
    }

    /**
     * 添加
     */
    public function add()
    {
        if (false === $this->request->isPost()) {
            // 分配下拉数据
            $service = new \app\admin\service\AgentService();
            $this->view->assign('adminList', $service->getAdminList());
            $this->view->assign('statusList', $service->getStatusList());
            return $this->view->fetch();
        }
        $params = $this->request->post("row/a");
        if (!$params) {
            $this->error(__('Parameter %s can not be empty', '')); 
        }
        try {
            // 是否采用模型验证
            $result = $this->model->validate(true)->save($params);
            if ($result === false) {
                $this->error($this->model->getError());
            }
        } catch (PDOException $e) {
            $this->error($e->getMessage());
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success();
    }

    /**
     * 编辑
     */
    public function edit($ids = null)
    {
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        if (false === $this->request->isPost()) {
            // 分配下拉数据
            $service = new \app\admin\service\AgentService();
            $this->view->assign('adminList', $service->getAdminList());
            $this->view->assign('statusList', $service->getStatusList());
            $this->view->assign("row", $row);
            return $this->view->fetch();
        }
        $params = $this->request->post("row/a");
        if (!$params) {
            $this->error(__('Parameter %s can not be empty', ''));
        }
        try {
            $result = $row->validate(true)->save($params);
            if ($result === false) {
                $this->error($row->getError());
            }
        } catch (PDOException $e) {
            $this->error($e->getMessage());
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
        $this->success();
    }

    /**
     * 获取城市列表
     */
    public function getCities()
    {
        $provinceCode = $this->request->param('province_code');
        if (!$provinceCode) {
            return json(['code' => 0, 'msg' => '省份代码不能为空', 'data' => []]);
        }
        $service = new AgentService();
        $result = $service->getCityList($provinceCode);
        return json(['code' => 1, 'msg' => null, 'data' => $result]);
    }

    /**
     * 获取区县列表
     */
    public function getDistricts()
    {
        $cityCode = $this->request->param('city_code');
        if (!$cityCode) {
            return json(['code' => 0, 'msg' => '城市代码不能为空', 'data' => []]);
        }
        $service = new AgentService();
        $result = $service->getDistrictList($cityCode);
        return json(['code' => 1, 'msg' => null, 'data' => $result]);
    }

    /**
     * 获取省份列表
     */
    public function getProvinceList()
    {
        $service = new AgentService();
        $result = $service->getProvinceList();
        return json(['code' => 1, 'msg' => null, 'data' => $result]);
    }

    /**
     * 分润管理入口
     * 将菜单入口重定向到分润记录列表，避免缺少Agent->profit()方法报错
     */
    public function profit()
    {
        return $this->redirect('profitrecord/index');
    }

    /**
     * 地域管理页面
     * 显示有代理的区域信息，按省-市-区层级结构展示
     */
    public function region()
    {
        if ($this->request->isAjax()) {
            // 获取有代理的区域数据，按层级结构展示
            $agents = Db::name('agent')
                ->alias('a')
                ->join('area ar', 'a.area_id = ar.id', 'left')
                ->field('a.id, a.agent_name, a.agent_type, a.area_id, ar.name, ar.level, ar.pid, ar.mergename')
                ->where('a.area_id', 'not null')
                ->order('ar.level asc, ar.id asc')
                ->select();
            
            // 构建层级结构数据
            $result = [];
            foreach ($agents as $agent) {
                $levelName = '';
                switch ($agent['level']) {
                    case 1:
                        $levelName = '省级';
                        break;
                    case 2:
                        $levelName = '市级';
                        break;
                    case 3:
                        $levelName = '区县级';
                        break;
                }
                
                $result[] = [
                    'id' => $agent['id'],
                    'name' => $agent['name'] ?: $agent['agent_name'],
                    'level' => $levelName,
                    'pid' => $agent['pid'],
                    'agent_name' => $agent['agent_name'],
                    'agent_type' => $agent['agent_type'],
                    'mergename' => $agent['mergename'] ?: $agent['name']
                ];
            }
            
            return json(['total' => count($result), 'rows' => $result]);
        }
        
        return $this->view->fetch();
    }
    public function getCharset()
    {
        $service = new \app\admin\service\AgentService();
        $info = $service->getCharsetInfo();
        return json(['code' => 1, 'msg' => null, 'data' => $info]);
    }
    public function getAreaStats()
    {
        $service = new \app\admin\service\AgentService();
        $info = $service->getAreaStats();
        return json(['code' => 1, 'msg' => null, 'data' => $info]);
    }
    /**
     * 兼容菜单/路由指向 agent/agent 的旧入口
     * 转发到 index，避免 HttpException 方法不存在
     */
    public function agent()
    {
        // 旧入口兼容：Ajax 时复用 index 的数据接口；非 Ajax 明确渲染 index 模板
        if ($this->request->isAjax()) {
            return $this->index();
        }
        return $this->view->fetch('index');
    }
    public function importAreas()
    {
        if ($this->request->isGet()) {
            return json(['code' => 0, 'msg' => '请使用POST方式调用', 'data' => null]);
        }
        $service = new \app\admin\service\AgentService();
        $res = $service->importAreasFromCityPickerData();
        if (isset($res['error'])) {
            return json(['code' => 0, 'msg' => $res['error'], 'data' => null]);
        }
        return json(['code' => 1, 'msg' => null, 'data' => $res]);
    }
}