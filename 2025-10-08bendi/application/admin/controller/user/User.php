<?php

namespace app\admin\controller\user;

use app\common\controller\Backend;
use app\common\library\Auth;

/**
 * 会员管理
 *
 * @icon fa fa-user
 */
class User extends Backend
{

    protected $relationSearch = true;
    protected $searchFields = 'id,username,nickname';
    
    /**
     * 无需登录的方法,用于前台用户设置为代理
     */
    protected $noNeedLogin = ['index', 'setagent', 'checkagent'];
    
    /**
     * 无需权限验证的方法,用于前台用户设置为代理
     */
    protected $noNeedRight = ['index', 'setagent', 'checkagent'];

    /**
     * @var \app\admin\model\User
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\User;
    }

    /**
     * 查看
     */
    public function index()
    {
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            //如果发送的来源是Selectpage，则转发到Selectpage
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $list = $this->model
                ->with('group')
                ->where($where)
                ->order($sort, $order)
                ->paginate($limit);
            foreach ($list as $k => $v) {
                $v->avatar = $v->avatar ? cdnurl($v->avatar, true) : letter_avatar($v->nickname);
                $v->hidden(['password', 'salt']);
            }
            $result = array("total" => $list->total(), "rows" => $list->items());

            return json($result);
        }
        return $this->view->fetch();
    }

    /**
     * 添加
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $this->token();
        }
        return parent::add();
    }

    /**
     * 编辑
     */
    public function edit($ids = null)
    {
        if ($this->request->isPost()) {
            $this->token();
        }
        $row = $this->model->get($ids);
        $this->modelValidate = true;
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        $this->view->assign('groupList', build_select('row[group_id]', \app\admin\model\UserGroup::column('id,name'), $row['group_id'], ['class' => 'form-control selectpicker']));
        return parent::edit($ids);
    }

    /**
     * 用户详情
     */
    public function user($ids = null)
    {
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        
        // 隐藏敏感信息
        $row->hidden(['password', 'salt']);
        
        // 处理头像
        $row->avatar = $row->avatar ? cdnurl($row->avatar, true) : letter_avatar($row->nickname);
        
        // 获取用户组信息
        if ($row->group) {
            $row->group_name = $row->group->name;
        }
        
        $this->view->assign("row", $row);
        return $this->view->fetch();
    }

    /**
     * 删除
     */
    public function del($ids = "")
    {
        if (!$this->request->isPost()) {
            $this->error(__("Invalid parameters"));
        }
        $ids = $ids ? $ids : $this->request->post("ids");
        $row = $this->model->get($ids);
        $this->modelValidate = true;
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        Auth::instance()->delete($row['id']);
        $this->success();
    }

    /**
     * 设置用户为代理
     */
    public function setAgent()
    {
        $id = $this->request->param('id');
        $ids = $this->request->param('ids');
        
        // 兼容两种参数传递方式
        if (!$id && $ids) {
            $id = $ids;
        }
        
        if (!$id) {
            $this->error(__('Parameter %s can not be empty', 'id'));
        }
        // 调试日志：入口与ID
        \think\Log::write('setAgent called with id: ' . $id, 'info');
        
        // 获取用户信息
        $user = $this->model->get($id);
        if (!$user) {
            $this->error(__('No Results were found'));
        }
        
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                try {
                    // 调试日志：提交参数
                    \think\Log::write('setAgent POST params: ' . json_encode($params, JSON_UNESCAPED_UNICODE), 'info');
                    $result = \app\admin\service\UserAgentService::setUserAsAgent($id, $params);
                    // 调试日志：服务层返回
                    \think\Log::write('setUserAsAgent result: ' . json_encode($result, JSON_UNESCAPED_UNICODE), 'info');
                    
                    if ($result['code'] == 1) {
                        $this->success($result['msg']);
                    } else {
                        // 添加错误信息兜底，避免空消息导致前端无法定位问题
                        $this->error($result['msg'] ?: '设置代理失败，请查看后台日志');
                    }
                } catch (\Exception $e) {
                    \think\Log::write('setAgent error: ' . $e->getMessage(), 'error');
                    $this->error($e->getMessage());
                }
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
        
        // 获取地区数据
        $areaData = \app\admin\service\UserAgentService::getAreaData();
        // 调试日志：地区数据条目数
        if (is_array($areaData)) { \think\Log::write('getAreaData count: ' . count($areaData), 'info'); }
        
        $this->view->assign("user", $user);
        $this->view->assign("areaData", $areaData);
        
        // 将地区数据传递给JavaScript
        $this->assign('areaDataJson', json_encode($areaData, JSON_UNESCAPED_UNICODE));
        
        return $this->view->fetch();
    }

    /**
     * 移除用户代理身份
     */
    public function removeAgent()
    {
        $ids = $this->request->param("ids");
        if (empty($ids)) {
            $this->error(__('Parameter %s can not be empty', 'ids'));
        }
        
        $ids = explode(',', $ids);
        
        try {
            foreach ($ids as $id) {
                $result = \app\admin\service\UserAgentService::removeUserAgent($id);
                
                if ($result['code'] != 1) {
                    $this->error($result['msg']);
                }
            }
            
            $this->success('移除代理身份成功');
        } catch (\Exception $e) {
            $this->error($e->getMessage());
        }
    }

    /**
     * 检查用户代理状态
     */
    public function checkAgent()
    {
        $id = $this->request->param('id');
        $ids = $this->request->param('ids');
        
        // 兼容两种参数传递方式
        if (!$id && $ids) {
            $id = $ids;
        }
        
        if (!$id) {
            $this->error(__('Parameter %s can not be empty', 'id'));
        }
        
        // 添加调试日志
        \think\Log::write('checkAgent called with id: ' . $id, 'info');
        
        try {
            $agent = \app\admin\service\UserAgentService::getUserAgent($id);
            
            \think\Log::write('getUserAgent result: ' . json_encode($agent), 'info');
            
            if ($agent) {
                return json([
                    'code' => 1,
                    'msg' => '该用户是代理',
                    'data' => [
                        'is_agent' => true,
                        'agent_info' => $agent
                    ],
                    'url' => '',
                    'wait' => 3
                ]);
            } else {
                return json([
                    'code' => 1,
                    'msg' => '该用户不是代理',
                    'data' => [
                        'is_agent' => false,
                        'agent_info' => null
                    ],
                    'url' => '',
                    'wait' => 3
                ]);
            }
        } catch (\Exception $e) {
            \think\Log::write('checkAgent error: ' . $e->getMessage(), 'error');
            $this->error($e->getMessage());
        }
    }

}
