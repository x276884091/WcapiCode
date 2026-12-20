<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | 客户服务 - 后台发票申请受理（含发票文件上传/下载）
// +----------------------------------------------------------------------
namespace app\clientserve\controller;

use app\clientserve\library\AdminTicket;
use app\clientserve\service\TicketService;

class Invoice extends AdminTicket
{
    protected $type = 'invoice';

    /**
     * 上传发票文件（PDF/JPG/JPEG/PNG，≤10MB），返回相对 public 的路径
     */
    public function upload()
    {
        if (!$this->request->isPost()) {
            $this->error('请求方式错误');
        }
        $file = $this->request->file('file');
        if (!$file) {
            $this->error('请选择要上传的发票文件');
        }
        $ext = strtolower(pathinfo($file->getInfo('name'), PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)) {
            $this->error('仅支持 PDF/JPG/JPEG/PNG 格式的发票文件');
        }
        $size = (int)$file->getSize();
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            $this->error('发票文件大小不能超过 10MB');
        }
        $folder  = 'uploads/clientserve/invoice/' . date('Ym');
        $saveDir = ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $folder) . DIRECTORY_SEPARATOR;
        if (!is_dir($saveDir) && !mkdir($saveDir, 0755, true)) {
            $this->error('上传目录创建失败，请检查 public/uploads 写权限');
        }
        $filename = date('YmdHis') . '_' . mt_rand(1000, 9999) . '.' . $ext;
        $info = $file->move($saveDir, $filename);
        if (!$info) {
            $this->error($file->getError() ?: '文件保存失败');
        }
        $this->success('上传成功', null, ['path' => $folder . '/' . $filename]);
    }

    /**
     * 下载发票文件（仅允许 public/uploads/clientserve/invoice 下的文件）
     */
    public function download()
    {
        $row        = $this->getRowOrFail();
        $attachment = isset($row['attachment']) ? trim((string)$row['attachment']) : '';
        if ($attachment === '') {
            $this->error('该申请尚未上传发票文件');
        }
        $publicDir = realpath(ROOT_PATH . 'public');
        $filePath  = realpath(ROOT_PATH . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($attachment, '/')));
        $prefix    = $publicDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'clientserve' . DIRECTORY_SEPARATOR . 'invoice' . DIRECTORY_SEPARATOR;
        if ($publicDir === false || $filePath === false || strpos($filePath, $prefix) !== 0 || !is_file($filePath)) {
            $this->error('发票文件不存在或已被清理');
        }
        return download($filePath, 'invoice-' . TicketService::code('invoice', $row['id']) . '.' . pathinfo($filePath, PATHINFO_EXTENSION));
    }
}
