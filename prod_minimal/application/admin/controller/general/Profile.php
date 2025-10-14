<?php

namespace app\admin\controller\general;

use app\admin\model\Admin;
use app\common\controller\Backend;
use app\common\model\Attachment;
use fast\Random;
use think\Session;
use think\Validate;
use think\Db;

/**
 * 个人配置
 *
 * @icon fa fa-user
 */
class Profile extends Backend
{
    protected $noNeedRight = ['unbindwechat','bindwechat'];
    protected $searchFields = 'id,title';

    /**
     * 查看
     */
    public function index()
    {
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            $this->model = model('AdminLog');
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();

            $list = $this->model
                ->where($where)
                ->where('admin_id', $this->auth->id)
                ->order($sort, $order)
                ->paginate($limit);

            $result = array("total" => $list->total(), "rows" => $list->items());

            return json($result);
        }
        return $this->view->fetch();
    }

    /**
     * 更新个人信息
     */
    public function update()
    {
        if ($this->request->isPost()) {
            $this->token();
            $params = $this->request->post("row/a");
            $params = array_filter(array_intersect_key(
                $params,
                array_flip(array('email', 'nickname', 'password', 'avatar'))
            ));
            unset($v);
            if (!Validate::is($params['email'], "email")) {
                $this->error(__("Please input correct email"));
            }
            if (isset($params['password'])) {
                if (!Validate::is($params['password'], "/^[\S]{6,30}$/")) {
                    $this->error(__("Please input correct password"));
                }
                $params['salt'] = Random::alnum();
                $params['password'] = md5(md5($params['password']) . $params['salt']);
            }

            // 头像校验与兜底：避免保存为不存在的文件
            if (array_key_exists('avatar', $params)) {
                $avatar = $params['avatar'];

                // 空值使用默认头像
                if (!$avatar) {
                    $params['avatar'] = '/assets/img/default-avatar.svg';
                } else {
                    $isDataUri = preg_match('/^data:image\//i', $avatar);
                    $isHttpUrl = preg_match('/^https?:\/\//i', $avatar);
                    $isAsset = strpos($avatar, '/assets/') === 0;
                    $isUpload = strpos($avatar, '/uploads/') === 0;

                    if ($isDataUri || $isHttpUrl || $isAsset) {
                        // 允许的资源类型，直接通过
                    } elseif ($isUpload) {
                        $fullPath = ROOT_PATH . 'public' . str_replace('/', DIRECTORY_SEPARATOR, $avatar);
                        $exists = is_file($fullPath);
                        if (!$exists) {
                            // 若物理文件不存在，再看是否存在附件记录
                            $attach = Attachment::where('url', '=', $avatar)->find();
                            if (!$attach) {
                                // 文件不存在则兜底为默认头像
                                $params['avatar'] = '/assets/img/default-avatar.svg';
                            }
                        }
                    } else {
                        // 非法/未知路径兜底
                        $params['avatar'] = '/assets/img/default-avatar.svg';
                    }
                }
            }
            $exist = Admin::where('email', $params['email'])->where('id', '<>', $this->auth->id)->find();
            if ($exist) {
                $this->error(__("Email already exists"));
            }
            if ($params) {
                $admin = Admin::get($this->auth->id);
                $admin->save($params);
                //因为个人资料面板读取的Session显示，修改自己资料后同时更新Session
                Session::set("admin", $admin->toArray());
                Session::set("admin.safecode", $this->auth->getEncryptSafecode($admin));
                $this->success('更新成功', null, ['avatar' => $admin->avatar]);
            }
            $this->error();
        }
        return;
    }

    /**
     * 绑定微信（手动输入OpenID）
     */
    public function bindwechat()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式错误']);
        }

        if (!$this->auth->isLogin()) {
            return json(['code' => 0, 'msg' => '请先登录']);
        }

        $openid = trim($this->request->post('openid', ''));
        if ($openid === '') {
            return json(['code' => 0, 'msg' => 'OpenID不能为空']);
        }
        if (strlen($openid) < 20 || strlen($openid) > 64) {
            return json(['code' => 0, 'msg' => 'OpenID格式不正确']);
        }

        // 检查是否已被其他管理员占用
        $exist = Admin::where('openid', $openid)->where('id', '<>', $this->auth->id)->find();
        if ($exist) {
            return json(['code' => 0, 'msg' => '该OpenID已被其他账号绑定']);
        }

        try {
            Db::startTrans();
            $admin = Admin::get($this->auth->id);
            $admin->save(['openid' => $openid]);

            // 同步写入 admin_wechat_binds 表，供小程序权限识别
            try {
                $appid = config('wechat.miniprogram.appid');
                // 先删除旧记录（同一管理员）
                \think\Db::name('admin_wechat_binds')->where(['admin_id' => $admin->id])->delete();
                // 再插入新绑定
                \think\Db::name('admin_wechat_binds')->insert([
                    'admin_id'   => $admin->id,
                    'appid'      => $appid,
                    'openid'     => $openid,
                    'nickname'   => '',
                    'headimgurl' => '',
                    'status'     => 'completed',
                    'bind_time'  => time(),
                    'create_time'=> time(),
                    'update_time'=> time(),
                ]);
            } catch (\Throwable $e) {
                // 表不存在或其它错误时忽略，不影响基础绑定
            }

            // 更新Session
            Session::set("admin", $admin->toArray());
            Session::set("admin.safecode", $this->auth->getEncryptSafecode($admin));

            Db::commit();
            return json(['code' => 1, 'msg' => '绑定成功', 'data' => ['openid' => $openid]]);
        } catch (\Exception $e) {
            Db::rollback();
            return json(['code' => 0, 'msg' => '绑定失败：' . $e->getMessage()]);
        }
    }

    /**
     * 解绑微信
     */
    public function unbindwechat()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方式错误']);
        }
        
        if (!$this->auth->isLogin()) {
            return json(['code' => 0, 'msg' => '请先登录']);
        }
        
        $admin = Admin::get($this->auth->id);
        if (empty($admin['openid'])) {
            return json(['code' => 0, 'msg' => '当前账号未绑定微信']);
        }
        
        try {
            // 开始事务
            Db::startTrans();
            
            // 清空openid
            $admin->save(['openid' => '']);
            
            // 同步删除 admin_wechat_binds 记录
            try {
                \think\Db::name('admin_wechat_binds')->where(['admin_id' => $admin['id']])->delete();
            } catch (\Throwable $e) {
                // 忽略错误（如表不存在）
            }

            // 更新session中的用户信息
            Session::set("admin", $admin->toArray());
            Session::set("admin.safecode", $this->auth->getEncryptSafecode($admin));
            
            Db::commit();
            
            return json(['code' => 1, 'msg' => '微信解绑成功']);
            
        } catch (\Exception $e) {
            Db::rollback();
            return json(['code' => 0, 'msg' => '解绑失败：' . $e->getMessage()]);
        }
    }
}
