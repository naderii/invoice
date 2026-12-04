<?php
declare(strict_types=1);

final class InvoiceMelipayamakClient
{
    public function __construct(private array $settings) {}

    public function configuredForOtp(): bool
    {
        return !empty($this->settings['username']) && !empty($this->settings['api_key']) && !empty($this->settings['otp_sender']);
    }

    public function configuredForText(): bool
    {
        return !empty($this->settings['username']) && !empty($this->settings['api_key']) && !empty($this->settings['sender']);
    }

    public function sendOtp(string $to, int $code): string
    {
        if (!$this->configuredForOtp()) throw new RuntimeException('SMS OTP is not configured.');
        return $this->request('/api/SendSMS/SendOtp', [
            'username'=>(string)$this->settings['username'], 'password'=>(string)$this->settings['api_key'],
            'to'=>$to, 'from'=>(string)$this->settings['otp_sender'], 'code'=>$code,
        ]);
    }

    public function sendText(string $to, string $text): string
    {
        if (!$this->configuredForText()) throw new RuntimeException('SMS text sending is not configured.');
        if (trim($text)==='' || strlen($text)>1200) throw new InvalidArgumentException('SMS text length is invalid.');
        return $this->request('/api/SendSMS/SendSMS', [
            'username'=>(string)$this->settings['username'], 'password'=>(string)$this->settings['api_key'],
            'to'=>$to, 'from'=>(string)$this->settings['sender'], 'text'=>$text, 'isFlash'=>'false',
        ]);
    }

    public function sendPattern(string $to, int $bodyId, string $arguments): string
    {
        if (empty($this->settings['username']) || empty($this->settings['api_key']) || $bodyId < 1) throw new RuntimeException('SMS pattern is not configured.');
        return $this->request('/api/SendSMS/BaseServiceNumber', [
            'username'=>(string)$this->settings['username'], 'password'=>(string)$this->settings['api_key'],
            'to'=>$to, 'bodyId'=>$bodyId, 'text'=>$arguments,
        ]);
    }

    private function request(string $path, array $payload): string
    {
        if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL extension is required for SMS.');
        $url='https://rest.payamak-panel.com'.$path;
        $ch=curl_init($url);
        curl_setopt_array($ch,[
            CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>http_build_query($payload),
            CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5, CURLOPT_TIMEOUT=>15,
            CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/x-www-form-urlencoded'],
        ]);
        $raw=curl_exec($ch); $http=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); $curlError=curl_errno($ch); curl_close($ch);
        if ($raw===false || $curlError!==0 || $http<200 || $http>=300) throw new RuntimeException('SMS provider transport failure.');
        $data=json_decode((string)$raw,true);
        if (!is_array($data) || (int)($data['RetStatus']??0)!==1 || !isset($data['Value'])) {
            // Never include provider response bodies: they may contain account metadata.
            $code=preg_replace('/[^0-9-]/','',(string)($data['Value']??$data['RetStatus']??'unknown'));
            throw new RuntimeException('SMS provider rejected the request (code '.substr((string)$code,0,20).').');
        }
        $value=(string)$data['Value'];
        if (!ctype_digit($value) || strlen($value)<=15) throw new RuntimeException('SMS provider returned an unsuccessful result (code '.substr($value,0,20).').');
        return substr($value,0,100);
    }
}
