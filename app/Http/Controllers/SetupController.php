<?php

namespace App\Http\Controllers;

use App\Services\EnvironmentSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;

class SetupController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAdministrator($request);

        return view('setup', ['settings' => [
            'mail_host' => config('mail.mailers.smtp.host'), 'mail_port' => config('mail.mailers.smtp.port'),
            'mail_username' => config('mail.mailers.smtp.username'), 'mail_from_address' => config('mail.from.address'),
            'mail_from_name' => config('mail.from.name'), 'mail_scheme' => config('mail.mailers.smtp.scheme') ?: 'smtp',
            'sms_provider' => config('sms.provider'), 'sms_gateway_url' => config('sms.gateway_url'),
            'sms_system_id' => config('sms.system_id'), 'sms_mobile_service_id' => config('sms.mobile_service_id'),
            'sms_sender_id' => config('sms.sender_id'), 'sms_sender_name' => config('sms.sender_name'),
            'mail_password_configured' => filled(config('mail.mailers.smtp.password')), 'sms_api_key_configured' => filled(config('sms.api_key')),
        ]]);
    }

    public function update(Request $request, EnvironmentSettingsService $environment): JsonResponse
    {
        $this->authorizeAdministrator($request);
        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:255'], 'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_username' => ['required', 'email', 'max:255'], 'mail_password' => ['nullable', 'string', 'min:8', 'max:255'],
            'mail_from_address' => ['required', 'email', 'max:255'], 'mail_from_name' => ['required', 'string', 'max:120'], 'mail_scheme' => ['required', 'in:smtp,smtps'],
            'sms_provider' => ['required', 'in:custom'], 'sms_gateway_url' => ['required', 'url', 'max:500'],
            'sms_system_id' => ['required', 'string', 'max:120'], 'sms_api_key' => ['nullable', 'string', 'min:8', 'max:255'],
            'sms_mobile_service_id' => ['required', 'string', 'max:80'], 'sms_sender_id' => ['required', 'string', 'max:80'], 'sms_sender_name' => ['required', 'string', 'max:120'],
        ]);
        $environment->write([
            'MAIL_MAILER' => 'smtp', 'MAIL_HOST' => $data['mail_host'], 'MAIL_PORT' => $data['mail_port'], 'MAIL_USERNAME' => $data['mail_username'],
            'MAIL_PASSWORD' => filled($data['mail_password']) ? $data['mail_password'] : null, 'MAIL_FROM_ADDRESS' => $data['mail_from_address'], 'MAIL_FROM_NAME' => $data['mail_from_name'], 'MAIL_SCHEME' => $data['mail_scheme'],
            'SMS_PROVIDER' => $data['sms_provider'], 'SMS_GATEWAY_URL' => $data['sms_gateway_url'], 'SMS_SYSTEM_ID' => $data['sms_system_id'],
            'SMS_API_KEY' => filled($data['sms_api_key']) ? $data['sms_api_key'] : null, 'SMS_MOBILE_SERVICE_ID' => $data['sms_mobile_service_id'], 'SMS_SENDER_ID' => $data['sms_sender_id'], 'SMS_SENDER_NAME' => $data['sms_sender_name'],
        ]);
        Artisan::call('config:clear');
        $this->applyRuntimeConfiguration($data);

        return response()->json(['message' => 'Email and SMS credentials were saved to .env. Passwords and API keys remain hidden.']);
    }

    private function authorizeAdministrator(Request $request): void
    {
        abort_unless(strcasecmp((string) $request->user()->email, (string) config('setup.admin_email')) === 0, 403);
    }

    private function applyRuntimeConfiguration(array $data): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => $data['mail_host'], 'mail.mailers.smtp.port' => $data['mail_port'], 'mail.mailers.smtp.username' => $data['mail_username'], 'mail.mailers.smtp.scheme' => $data['mail_scheme'], 'mail.from.address' => $data['mail_from_address'], 'mail.from.name' => $data['mail_from_name'], 'sms.provider' => $data['sms_provider'], 'sms.gateway_url' => $data['sms_gateway_url'], 'sms.system_id' => $data['sms_system_id'], 'sms.mobile_service_id' => $data['sms_mobile_service_id'], 'sms.sender_id' => $data['sms_sender_id'], 'sms.sender_name' => $data['sms_sender_name']]);
        if (filled($data['mail_password'])) {
            config(['mail.mailers.smtp.password' => $data['mail_password']]);
        }
        if (filled($data['sms_api_key'])) {
            config(['sms.api_key' => $data['sms_api_key']]);
        }
    }
}
