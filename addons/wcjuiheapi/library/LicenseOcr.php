<?php

namespace addons\wcjuiheapi\library;

/**
 * 营业执照OCR识别
 * 接口标识：licenserecognition
 *
 * 响应 data 字段：credit_code / company_name / company_type / legal_person /
 *                registered_capital / establish_date / business_scope
 * 图片参数名：file（与 file_id / file_base64 三选一）
 */
class LicenseOcr extends BaseClient
{
    protected $jkMark = 'licenserecognition';

    /**
     * 识别营业执照照片
     * @param string $imgurl 营业执照照片URL
     * @return string JSON字符串
     */
    public function recognize($imgurl)
    {
        $imageUrl = $this->normalizeImageUrl($imgurl);
        return $this->callApi($this->jkMark, ['file' => $imageUrl]);
    }
}
