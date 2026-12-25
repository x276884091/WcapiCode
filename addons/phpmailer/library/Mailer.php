<?php
// +----------------------------------------------------------------------
// | Wccms [ 网程CMS ]
// +----------------------------------------------------------------------
// | Copyright (c) 2025 网程科技 http://www.phpwc.com
// | Author: 网程科技（http://www.phpwc.com/）
// +----------------------------------------------------------------------

// +----------------------------------------------------------------------
// | phpemail类
// +----------------------------------------------------------------------
namespace addons\phpmailer\library;

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

class Mailer
{
    /**
     * phpmailer对象
     */
    protected $mail = [];

    /**
     * 错误内容
     */
    protected $_error = '';

    /**
     * 默认配置
     */
    public $options = [
        'debug' => 0, //关闭调式模式
    ];

    /**
     * 构造函数
     * @param array $options
     */
    public function __construct($options = [])
    {
        /*if ($config = \think\facade\Config::get('app.')) {
        $this->options = array_merge($this->options, $config);
        }*/

        $this->options         = array_merge($this->options, $options);
        $securArr              = [1 => 'tls', 2 => 'ssl'];
        $this->mail            = new PHPMailer(true);
        $this->mail->SMTPDebug = $this->options['debug'];
        $this->mail->isSMTP();
        $this->mail->Host = $this->options['mail_smtp_host']; //SMTP服务器
        // 设置为“需要验证”
        if ($this->options['mail_auth']) {
            $this->mail->SMTPAuth = true;
        } else {
            $this->mail->SMTPAuth = false;
        }
        $this->mail->Username   = $this->options['mail_smtp_user']; //SMTP username
        $this->mail->Password   = $this->options['mail_smtp_pass']; // SMTP password
        $this->mail->SMTPSecure = isset($securArr[$this->options['mail_verify_type']]) ? $securArr[$this->options['mail_verify_type']] : ''; //支持TLS加密,还接受了ssl
        $this->mail->Port       = $this->options['mail_smtp_port']; //TCP端口连接

        //设置发件人
        $this->from($this->options['mail_from']);
    }

    /**
     * 设置邮件主题
     * @param string $subject
     * @return $this
     */
    public function subject($subject)
    {
        $this->options['subject'] = $this->sanitizeHeaderValue($subject);
        return $this;
    }

    /**
     * 设置发件人
     * @param string $email
     * @param string $name
     * @return $this
     */
    public function from($email, $name = ''){
        $this->options['from']      = $this->sanitizeHeaderValue($email);
        $this->options['from_name'] = $this->sanitizeHeaderValue($name);
        return $this;
    }

    /**
     * 设置邮件正文
     * @param string $body
     * @param boolean $ishtml
     * @return $this
     */
    public function message($body, $ishtml = true)
    {
        $this->options['body']   = $body;
        $this->options['ishtml'] = $ishtml;
        return $this;
    }

    /**
     * 设置收件人
     * @param string $email
     * @param string $name
     * @return $this
     */
    public function to($email, $name = '')
    {
        $this->options['to']      = $this->sanitizeHeaderValue($email);
        $this->options['to_name'] = $this->sanitizeHeaderValue($name);
        return $this;
    }

    /**
     * 清理邮件头字段，防止 CR/LF 头注入
     * @param string $value
     * @return string
     */
    protected function sanitizeHeaderValue($value)
    {
        return trim(str_replace(["\r", "\n", "\0"], '', (string) $value));
    }

    //发送邮件
    public function send()
    {
        $result = false;
		$q_set = \think\facade\config::get('app.'); //获取全局站点设置
        switch ($this->options['mail_type']) {
            case 1:
                try
                {
                    //使用phpmailer发送
                    $siteName = $this->sanitizeHeaderValue(isset($q_set['web_site_xtname']) ? $q_set['web_site_xtname'] : '');
                    $this->mail->setFrom($this->sanitizeHeaderValue($this->options['from']), $siteName);
                    $this->mail->addAddress($this->sanitizeHeaderValue($this->options['to']), $this->sanitizeHeaderValue($this->options['to_name']));
                    $this->mail->Subject = $this->sanitizeHeaderValue($this->options['subject']);
                    if ($this->options['ishtml']) {
                        $this->mail->isHTML(true);
                        $this->mail->Body = $this->options['body'];
                    } else {
                        $this->mail->AltBody = $this->options['body'];
                    }

                    $result = $this->mail->send();
                } catch (Exception $e) {
                    $this->setError($e->getMessage());
                }
                $this->setError($result ? '' : $this->mail->ErrorInfo);
                break;
            case 2:
                //使用mail方法发送邮件
                $charset = $this->sanitizeHeaderValue(isset($this->options['charset']) ? $this->options['charset'] : 'UTF-8');
                $to      = $this->sanitizeHeaderValue($this->options['to']);
                $toName  = $this->sanitizeHeaderValue($this->options['to_name']);
                $from    = $this->sanitizeHeaderValue($this->options['from']);
                $siteName = $this->sanitizeHeaderValue(isset($q_set['web_site_xtname']) ? $q_set['web_site_xtname'] : '');
                $subject = $this->sanitizeHeaderValue($this->options['subject']);
                $headers = 'MIME-Version: 1.0' . "\r\n";
                $headers .= "Content-type: text/html; charset=" . $charset . "\r\n";
                $headers .= "To: {$toName} <{$to}>\r\n"; //收件人
                $headers .= "From: {$siteName} <{$from}>\r\n"; //发件人
                $result = mail($to, $subject, $this->options['body'], $headers);
                $this->setError($result ? '' : error_get_last()['message']);
                break;
            default:
                $this->setError('邮件功能已关闭');
                break;
        }
        return $result;
    }

    /**
     * 获取最后产生的错误
     * @return string
     */
    public function getError()
    {
        return $this->_error;
    }

    /**
     * 设置错误
     * @param string $error 信息信息
     */
    protected function setError($error)
    {
        $this->_error = $error;
    }

}
