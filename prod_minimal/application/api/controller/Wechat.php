<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\UnifiedResponse;
use app\common\model\User;
use app\common\library\PermissionService;
use think\Db;
use think\Exception;
use think\Cache;

/**
 * 微信小程序登录接口
 */
class Wechat extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    // 微信小程序配置
    private function getWxConfig()
    {
        $config = config('wechat.miniprogram');
        return [
            'appid' => $config['appid'] ?? '',
            'secret' => $config['secret'] ?? ''
        ];
    }

    /**
     * 获取微信用户列表
     */
    public function users()
    {
        try {
            $users = \think\Db::name('user')
                ->field('id,openid,nickname,headimgurl,sex,createtime')
                ->order('createtime desc')
                ->limit(20)
                ->select();

            return UnifiedResponse::success([
                'list' => $users,
                'total' => count($users)
            ], '获取成功');
        } catch (\Exception $e) {
            return UnifiedResponse::error('获取失败: ' . $e->getMessage());
        }
    }

    /**
     * 微信小程序登录
     * @param string $code 临时凭证
     * @param array $userInfo 用户信息
     */
    public function login()
    {
        $code = $this->request->post('code');
        $userInfo = $this->request->post('userInfo/a', []);

        if (!$code) {
            return UnifiedResponse::error('缺少code参数');
        }

        try {
            // 1. 用code换取openid和session_key
            $wxData = $this->getWxUserData($code);
            
            if (!$wxData || !isset($wxData['openid'])) {
                return UnifiedResponse::error('微信登录失败，请重试');
            }

            $openid = $wxData['openid'];
            $session_key = $wxData['session_key'] ?? '';
            $unionid = $wxData['unionid'] ?? '';

            // 2. 查找或创建用户
            $user = User::where('openid', $openid)->find();
            
            if (!$user) {
                // 创建新用户
                $userData = [
                    'openid' => $openid,
                    'unionid' => $unionid,
                    'session_key' => $session_key,
                    'username' => 'wx_' . substr($openid, -10), // 生成唯一用户名
                    'nickname' => $this->getValidNickname($userInfo),
                    'avatar' => $userInfo['avatarUrl'] ?? '',
                    'gender' => $userInfo['gender'] ?? 0,
                    'wxuser_info' => json_encode($userInfo, JSON_UNESCAPED_UNICODE),
                    'loginip' => $this->request->ip(),
                    'joinip' => $this->request->ip(),
                    'jointime' => time(),
                    'createtime' => time(),
                    'updatetime' => time(),
                    'status' => 'normal'
                ];
                
                $user = User::create($userData);
            } else {
                // 更新现有用户信息
                $updateData = [
                    'session_key' => $session_key,
                    'loginip' => $this->request->ip(),
                    'prevtime' => $user->logintime,
                    'logintime' => time(),
                    'updatetime' => time()
                ];
                
                // 如果返回了unionid，也更新
                if (!empty($unionid)) {
                    $updateData['unionid'] = $unionid;
                }
                
                // 如果有新的用户信息，也更新
                if (!empty($userInfo)) {
                    $updateData['nickname'] = $this->getValidNickname($userInfo, $user->nickname);
                    $updateData['avatar'] = $userInfo['avatarUrl'] ?? $user->avatar;
                    $updateData['gender'] = $userInfo['gender'] ?? $user->gender;
                    $updateData['wxuser_info'] = json_encode($userInfo, JSON_UNESCAPED_UNICODE);
                }
                
                $user->save($updateData);
            }

            // 3. 生成自定义token（使用FastAdmin的Token系统）
            $token = $this->generateToken($user->id);
            
            // 4. 更新用户token到数据库
            $user->save(['token' => $token]);
            
            // 5. 设置Token到FastAdmin的Token系统
            $expire_time = config('wechat.token.expire_time', 7 * 24 * 360000000000000);
            \app\common\library\Token::set($token, $user->id, $expire_time);
            
            // 6. 同时缓存用户信息（备用）
            Cache::set('user_token_' . $token, [
                'user_id' => $user->id,
                'openid' => $openid,
                'expire_time' => time() + $expire_time
            ], $expire_time);

            // 6. 计算并附加角色标识（基于绑定与后台权限）
            $isAdmin = false; $isMerchant = false; $isSupplier = false;
            try {
                $appid = config('wechat.miniprogram.appid');
                // 优先按绑定表识别（同一小程序）
                $bind = Db::name('admin_wechat_binds')->where([
                    'appid'  => $appid,
                    'openid' => $openid,
                ])->find();
                if ($bind && !empty($bind['admin_id'])) {
                    $adminId = (int)$bind['admin_id'];
                    $isSupplier = PermissionService::isSupplier($adminId);
                    $isMerchant = PermissionService::isMerchant($adminId);
                    $isAdmin = true;
                } else {
                    // 其次尝试直接匹配后台管理员表的openid
                    $admin = Db::name('admin')->where('openid', $openid)->field('id,status')->find();
                    if ($admin) {
                        $adminId = (int)$admin['id'];
                        $isSupplier = PermissionService::isSupplier($adminId);
                        $isMerchant = PermissionService::isMerchant($adminId);
                        // 如果管理员账号绑定了该openid，则视为管理员（与核销逻辑一致）
                        $isAdmin = true;
                    }
                }
            } catch (\Throwable $e) {
                // 忽略角色识别异常，保持登录返回
            }

            // 7. 返回登录结果（包含openid与角色供前端使用）
            return UnifiedResponse::success([
                'token' => $token,
                'user_id' => $user->id,
                'openid' => $openid,
                'nickname' => $user->nickname,
                'avatar' => $user->avatar,
                'is_new' => !isset($user->logintime) || $user->logintime == time(),
                'is_admin' => $isAdmin ? 1 : 0,
                'is_merchant' => $isMerchant ? 1 : 0,
                'is_supplier' => $isSupplier ? 1 : 0,
            ], '登录成功');

        } catch (Exception $e) {
            return UnifiedResponse::error('登录失败：' . $e->getMessage());
        }
    }

    /**
     * 获取用户信息
     */
    public function getUserInfo()
    {
        $token = $this->request->header('Authorization') ?: $this->request->post('token');
        
        if (!$token) {
            return UnifiedResponse::error('缺少token参数', null, 401);
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        try {
            // 优先使用 FastAdmin Token 系统
            $user_id = null;
            try {
                $tokenData = \app\common\library\Token::get($token);
                if ($tokenData && isset($tokenData['user_id'])) {
                    $user_id = $tokenData['user_id'];
                } else {
                    throw new \Exception('FastAdmin Token验证失败');
                }
            } catch (\Exception $e) {
                // 兼容旧版本：尝试读取缓存，处理反序列化异常并回退到数据库
                $cache_data = null;
                try {
                    $cache_data = Cache::get('user_token_' . $token);
                } catch (\Throwable $te) {
                    // 缓存数据损坏（如 unserialize 错误），删除后回退
                    try { Cache::rm('user_token_' . $token); } catch (\Throwable $_) {}
                    $cache_data = null;
                }

                if (!$cache_data) {
                    // 尝试数据库直接验证token
                    $userRow = Db::name('user')->where('token', $token)->find();
                    if ($userRow) {
                        $user_id = $userRow['id'];
                        // 回填缓存，默认延长1年
                        try {
                            Cache::set('user_token_' . $token, [
                                'user_id' => $userRow['id'],
                                'openid' => $userRow['openid'] ?? '',
                                'expire_time' => time() + (365 * 24 * 3600)
                            ], 365 * 24 * 3600);
                        } catch (\Throwable $_) {}
                    } else {
                        return UnifiedResponse::error('token无效或已过期', null, 401);
                    }
                } else {
                    // 如果过期但用户存在，则延长
                    if (isset($cache_data['expire_time']) && $cache_data['expire_time'] < time()) {
                        $userRow = Db::name('user')->where('id', $cache_data['user_id'])->find();
                        if ($userRow) {
                            try {
                                Cache::set('user_token_' . $token, [
                                    'user_id' => $userRow['id'],
                                    'openid' => $userRow['openid'] ?? '',
                                    'expire_time' => time() + (365 * 24 * 3600)
                                ], 365 * 24 * 3600);
                            } catch (\Throwable $_) {}
                            $user_id = $userRow['id'];
                        } else {
                            return UnifiedResponse::error('token无效或已过期', null, 401);
                        }
                    } else {
                        $user_id = $cache_data['user_id'];
                    }
                }
            }

            $user = User::find($user_id);
            
            if (!$user) {
                return UnifiedResponse::error('用户不存在', null, 404);
            }

            return UnifiedResponse::success('获取成功', [
                'id' => $user->id,
                'nickname' => $user->nickname,
                'avatar' => $user->avatar,
                'gender' => $user->gender,
                'level' => $user->level,
                'money' => $user->money,
                'score' => $user->score,
                'mobile' => $user->mobile,
                'email' => $user->email,
                'bio' => $user->bio,
                'birthday' => $user->birthday,
                // 兼容数值/字符串时间，避免 non well formed numeric 警告
                'createtime' => (function ($v) {
                    if (empty($v)) return '';
                    if (is_numeric($v)) return date('Y-m-d H:i:s', (int)$v);
                    $ts = @strtotime($v);
                    return $ts ? date('Y-m-d H:i:s', $ts) : '';
                })($user->createtime),
                'logintime' => (function ($v) {
                    if (empty($v)) return '';
                    if (is_numeric($v)) return date('Y-m-d H:i:s', (int)$v);
                    $ts = @strtotime($v);
                    return $ts ? date('Y-m-d H:i:s', $ts) : '';
                })($user->logintime)
            ]);

        } catch (Exception $e) {
            return UnifiedResponse::error('获取用户信息失败：' . $e->getMessage());
        }
    }

    /**
     * 更新用户信息
     */
    public function updateUserInfo()
    {
        $token = $this->request->header('Authorization') ?: $this->request->post('token');
        
        if (!$token) {
            return UnifiedResponse::error('缺少token参数', null, 401);
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        try {
            // 优先使用 FastAdmin Token 系统
            $user_id = null;
            try {
                $tokenData = \app\common\library\Token::get($token);
                if ($tokenData && isset($tokenData['user_id'])) {
                    $user_id = $tokenData['user_id'];
                } else {
                    throw new \Exception('FastAdmin Token验证失败');
                }
            } catch (\Exception $e) {
                // 兼容旧版本：尝试读取缓存，处理反序列化异常并回退到数据库
                $cache_data = null;
                try {
                    $cache_data = Cache::get('user_token_' . $token);
                } catch (\Throwable $te) {
                    // 缓存数据损坏（如 unserialize 错误），删除后回退
                    try { Cache::rm('user_token_' . $token); } catch (\Throwable $_) {}
                    $cache_data = null;
                }

                if (!$cache_data) {
                    // 尝试数据库直接验证token
                    $userRow = Db::name('user')->where('token', $token)->find();
                    if ($userRow) {
                        $user_id = $userRow['id'];
                        // 回填缓存，默认延长1年
                        try {
                            Cache::set('user_token_' . $token, [
                                'user_id' => $userRow['id'],
                                'openid' => $userRow['openid'] ?? '',
                                'expire_time' => time() + (365 * 24 * 3600)
                            ], 365 * 24 * 3600);
                        } catch (\Throwable $_) {}
                    } else {
                        return UnifiedResponse::error('token无效或已过期', null, 401);
                    }
                } else {
                    // 如果过期但用户存在，则延长
                    if (isset($cache_data['expire_time']) && $cache_data['expire_time'] < time()) {
                        $userRow = Db::name('user')->where('id', $cache_data['user_id'])->find();
                        if ($userRow) {
                            try {
                                Cache::set('user_token_' . $token, [
                                    'user_id' => $userRow['id'],
                                    'openid' => $userRow['openid'] ?? '',
                                    'expire_time' => time() + (365 * 24 * 3600)
                                ], 365 * 24 * 3600);
                            } catch (\Throwable $_) {}
                            $user_id = $userRow['id'];
                        } else {
                            return UnifiedResponse::error('token无效或已过期', null, 401);
                        }
                    } else {
                        $user_id = $cache_data['user_id'];
                    }
                }
            }

            $user = User::find($user_id);
            
            if (!$user) {
                return UnifiedResponse::error('用户不存在', null, 404);
            }

            // 获取可更新的字段
            $allowFields = ['nickname', 'avatar', 'gender', 'mobile', 'bio', 'birthday'];
            $updateData = [];
            
            foreach ($allowFields as $field) {
                $value = $this->request->post($field);
                if ($value !== null) {
                    $updateData[$field] = $value;
                }
            }

            if (empty($updateData)) {
                return UnifiedResponse::error('没有需要更新的数据');
            }

            $updateData['updatetime'] = time();
            $user->save($updateData);

            return UnifiedResponse::success('更新成功', [
                'id' => $user->id,
                'nickname' => $user->nickname,
                'avatar' => $user->avatar,
                'gender' => $user->gender,
                'mobile' => $user->mobile,
                'bio' => $user->bio,
                'birthday' => $user->birthday
            ]);

        } catch (Exception $e) {
            return UnifiedResponse::error('更新用户信息失败：' . $e->getMessage());
        }
    }

    /**
     * 验证token
     */
    public function verifyToken()
    {
        $token = $this->request->header('Authorization') ?: $this->request->post('token');
        
        if (!$token) {
            return UnifiedResponse::error('缺少token参数', null, 401);
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        $cache_data = Cache::get('user_token_' . $token);
        
        if (!$cache_data || $cache_data['expire_time'] < time()) {
            return UnifiedResponse::error('token无效或已过期', null, 401);
        }

        return UnifiedResponse::success('token有效', [
            'user_id' => $cache_data['user_id'],
            'expire_time' => $cache_data['expire_time']
        ]);
    }

    /**
     * 用户退出登录
     */
    public function logout()
    {
        $token = $this->request->header('Authorization') ?: $this->request->post('token');
        
        if (!$token) {
            return UnifiedResponse::error('缺少token参数', null, 401);
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        // 删除缓存
        Cache::rm('user_token_' . $token);

        return UnifiedResponse::success('退出成功');
    }

    /**
     * 调用微信API获取用户数据
     * 参考文档：https://developers.weixin.qq.com/miniprogram/dev/OpenApiDoc/user-login/code2Session.html
     */
    private function getWxUserData($code)
    {
        $wxConfig = $this->getWxConfig();
        
        if (empty($wxConfig['appid']) || empty($wxConfig['secret'])) {
            throw new Exception('微信小程序配置未设置，请联系管理员');
        }

        // 构建微信API请求URL（GET请求）
        $url = config('wechat.api')['jscode2session'] ?? 'https://api.weixin.qq.com/sns/jscode2session';
        $params = [
            'appid' => $wxConfig['appid'],
            'secret' => $wxConfig['secret'],
            'js_code' => $code,
            'grant_type' => 'authorization_code'
        ];

        $query = http_build_query($params);
        $final_url = $url . '?' . $query;
        
        // 使用GET请求调用微信API
        $response = file_get_contents($final_url);
        
        if (!$response) {
            throw new Exception('请求微信API失败，请检查网络连接');
        }

        $data = json_decode($response, true);
        
        if (!$data) {
            throw new Exception('微信API返回数据格式错误');
        }
        
        // 根据官方文档处理错误码
        if (isset($data['errcode']) && $data['errcode'] != 0) {
            $errorMessage = $this->getWechatErrorMessage($data['errcode'], $data['errmsg'] ?? '');
            throw new Exception($errorMessage);
        }
        
        // 验证必要字段
        if (empty($data['openid'])) {
            throw new Exception('微信API未返回openid');
        }

        return $data;
    }
    
    /**
     * 根据微信错误码返回友好的错误信息
     */
    private function getWechatErrorMessage($errcode, $errmsg)
    {
        $errorMessages = [
            40029 => 'code已过期或无效，请重新登录',
            45011 => 'API调用太频繁，请稍后再试',
            40226 => '登录存在风险，暂时无法登录',
            -1 => '微信服务繁忙，请稍后重试'
        ];
        
        return $errorMessages[$errcode] ?? "微信登录失败：{$errmsg}（错误码：{$errcode}）";
    }
    
    /**
     * 获取有效的用户昵称
     * 处理微信隐私保护政策导致的默认昵称问题
     */
    private function getValidNickname($userInfo, $currentNickname = '')
    {
        $nickName = $userInfo['nickName'] ?? '';
        
        // 如果微信返回的是默认昵称"微信用户"，尝试生成更友好的昵称
        if (empty($nickName) || $nickName === '微信用户') {
            // 如果已有昵称，保持不变
            if (!empty($currentNickname) && $currentNickname !== '微信用户') {
                return $currentNickname;
            }
            
            // 生成基于地区的昵称
            $region = '';
            if (!empty($userInfo['city'])) {
                $region = $userInfo['city'];
            } elseif (!empty($userInfo['province'])) {
                $region = $userInfo['province'];
            } elseif (!empty($userInfo['country'])) {
                $region = $userInfo['country'];
            }
            
            if ($region && $region !== '微信用户') {
                return $region . '用户';
            }
            
            // 最后使用随机昵称
            $randomNames = ['热心用户', '神秘用户', '匿名用户', '新用户'];
            return $randomNames[array_rand($randomNames)];
        }
        
        return $nickName;
    }

    /**
     * 生成token
     */
    private function generateToken($userId)
    {
        return md5($userId . time() . rand(1000, 9999) . 'tvdemo_salt');
    }
}
