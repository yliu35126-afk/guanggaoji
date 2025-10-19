<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Request;

class Appversion extends Backend
{
    // 引入通用后台Trait，提供 index/recyclebin/selectpage 等通用方法
    use \app\admin\library\traits\Backend;

    /** @var \app\admin\model\AppVersion */
    protected $model = null;

    // 开启快速搜索字段
    protected $searchFields = 'version_name,version_code,apk_url,update_log,sha256';

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\AppVersion();
    }

    /**
     * 在新增与编辑后，同步生成 public/apk/manifest.json
     */
    protected function syncManifestFromDb()
    {
        // 读取所有版本作为历史，按 version_code 降序
        $list = $this->model->order('version_code', 'desc')->select();
        $history = [];

        foreach ($list as $row) {
            $apkUrl = (string)$row['apk_url'];
            $entry = [
                'version_code' => (int)$row['version_code'],
                'version_name' => (string)$row['version_name'],
                'url' => $apkUrl,
                'force_update' => (int)$row['force_update'] ? true : false,
                'sha256' => (string)$row['sha256'],
                'size' => isset($row['size']) ? (int)$row['size'] : null,
                'update_log' => (string)$row['update_log'],
                'release_time' => (string)$row['release_time'],
            ];
            $history[] = $entry;
        }

        $latest = isset($history[0]) ? $history[0] : null;
        $manifest = [
            'latest' => $latest,
            'history' => $history,
        ];

        $manifestPath = ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR . 'manifest.json';
        // 确保目录存在
        @mkdir(dirname($manifestPath), 0777, true);
        file_put_contents($manifestPath, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return $manifestPath;
    }

    /**
     * 新增版本
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post('row/a');
            if (!$params) {
                $this->error(__('Parameter %s can not be empty', 'row'));
            }
            // 处理布尔开关
            $params['force_update'] = isset($params['force_update']) ? (int)$params['force_update'] : 0;

            $result = $this->model->allowField(true)->save($params);
            if ($result === false) {
                $this->error(__('No rows were inserted'));
            }
            $path = $this->syncManifestFromDb();
            $this->success(__('Added successfully, manifest updated'), null, ['manifest' => $path]);
        }
        return $this->view->fetch();
    }

    /**
     * 编辑版本
     */
    public function edit($ids = null)
    {
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        if ($this->request->isPost()) {
            $params = $this->request->post('row/a');
            if (!$params) {
                $this->error(__('Parameter %s can not be empty', 'row'));
            }
            $params['force_update'] = isset($params['force_update']) ? (int)$params['force_update'] : 0;
            $result = $row->allowField(true)->save($params);
            if ($result === false) {
                $this->error(__('No rows were updated'));
            }
            $path = $this->syncManifestFromDb();
            $this->success(__('Updated successfully, manifest synced'), null, ['manifest' => $path]);
        }
        $this->view->assign('row', $row);
        return $this->view->fetch();
    }

    /**
     * 删除版本
     */
    public function del($ids = '')
    {
        if (!$ids) {
            $this->error(__('Parameter %s can not be empty', 'ids'));
        }
        $pk = $this->model->getPk();
        $this->model->where($pk, 'in', explode(',', $ids))->delete();
        $path = $this->syncManifestFromDb();
        $this->success(__('Deleted successfully, manifest synced'), null, ['manifest' => $path]);
    }
}