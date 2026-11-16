<?php

namespace addons\wcjuiheapi\library;

/**
 * 身份证OCR识别
 * 接口标识：idimage
 *
 * side 留空自动识别正反面，响应 data.side 返回 front/back
 * 正面 data 字段：name / sex / nation / birth / address / id_number
 * 反面 data 字段：issue_authority / valid_start / valid_end（「长期」或 YYYY-MM-DD）
 * 图片参数名：file（与 file_id / file_base64 三选一）
 */
class IdCardOcr extends BaseClient
{
    protected $jkMark = 'idimage';

    /**
     * 识别身份证照片
     * @param string $imgurl 身份证照片URL
     * @param string $side   识别面：front=正面 back=反面，留空自动识别
     * @return string JSON字符串
     */
    public function recognize($imgurl, $side = '')
    {
        $imageUrl = $this->normalizeImageUrl($imgurl);
        $params = ['file' => $imageUrl];
        if ($side !== '') {
            $params['side'] = $side;
        }
        return $this->callApi($this->jkMark, $params);
    }
}
