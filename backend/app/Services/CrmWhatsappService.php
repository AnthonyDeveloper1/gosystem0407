<?php

namespace App\Services;

use App\Models\CrmWhatsappSetting;
use App\Support\CrmWhatsappPhoneNormalizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

class CrmWhatsappService
{
    public function __construct(
        private readonly CrmWhatsappSettingsService $settingsService,
    ) {}

    public function sendTestConnection(): array
    {
        $setting = $this->settingsService->get();

        if (! $setting->active) {
            return $this->failure('Active la integración CRM WhatsApp antes de probar la conexión.');
        }

        if (empty($setting->endpoint_api)) {
            return $this->failure('Configure el endpoint API antes de probar la conexión.');
        }

        if (! $setting->hasApiToken()) {
            return $this->failure('Configure el token API antes de probar la conexión.');
        }

        if (empty($setting->test_phone)) {
            return $this->failure('Configure el número de prueba antes de probar la conexión.');
        }

        try {
            $result = $this->sendTextMessage(
                $setting,
                $setting->test_phone,
                'Prueba de conexión desde GO Systems.',
                'test_connection',
            );

            if ($result['success']) {
                $result['message'] = 'Mensaje de prueba enviado correctamente.';
            }

            return $result;
        } catch (InvalidArgumentException $e) {
            return $this->failure($e->getMessage());
        } catch (Throwable $e) {
            Log::error('CrmWhatsappService: error inesperado en prueba de conexión.', [
                'error' => $e->getMessage(),
            ]);

            return $this->failure('No se pudo enviar el mensaje de prueba.');
        }
    }

    public function sendTextMessage(
        CrmWhatsappSetting $setting,
        string $rawPhone,
        string $message,
        string $context = 'manual',
        array $meta = [],
    ): array {
        if (empty($setting->endpoint_api)) {
            throw new InvalidArgumentException('No hay endpoint API configurado.');
        }

        $token = $setting->decrypted_api_token;
        if (empty($token)) {
            throw new InvalidArgumentException('No hay token API configurado.');
        }

        $number = CrmWhatsappPhoneNormalizer::normalize($rawPhone);
        $endpoint = rtrim((string) $setting->endpoint_api, '/');

        $payload = [
            'number'        => $number,
            'body'          => $message,
            'userId'        => '',
            'queueId'       => '',
            'sendSignature' => false,
            'closeTicket'   => false,
        ];

        try {
            $http = Http::acceptJson()
                ->asJson()
                ->withToken($token)
                ->timeout(20);

            if (app()->environment('local')) {
                $http = $http->withoutVerifying();
            }

            $response = $http->post($endpoint, $payload);

            if ($response->successful()) {
                $responseBody = $response->json() ?? $response->body();
                $this->recordSend(array_merge($meta, [
                    'context'       => $context,
                    'number'        => $number,
                    'message'       => $message,
                    'status'        => 'sent',
                    'status_code'   => $response->status(),
                    'response'      => $responseBody,
                    'response_body' => is_string($responseBody) ? $responseBody : json_encode($responseBody),
                    'sent_at'       => now(),
                ]));

                return [
                    'success' => true,
                    'message' => 'Mensaje enviado correctamente.',
                    'ready'   => true,
                ];
            }

            $errorDetail = $this->extractErrorMessage($response->json(), $response->body(), $response->status());

            $this->recordSend(array_merge($meta, [
                'context'       => $context,
                'number'        => $number,
                'message'       => $message,
                'status'        => 'failed',
                'status_code'   => $response->status(),
                'response'      => $errorDetail,
                'response_body' => $errorDetail,
                'error_message' => $errorDetail,
            ]));

            Log::warning('CrmWhatsappService: fallo al enviar mensaje.', [
                'context'  => $context,
                'number'   => $number,
                'status'   => $response->status(),
                'response' => $errorDetail,
            ]);

            return $this->failure('No se pudo enviar el mensaje de prueba.');
        } catch (Throwable $e) {
            $this->recordSend(array_merge($meta, [
                'context'       => $context,
                'number'        => $number,
                'message'       => $message,
                'status'        => 'failed',
                'response'      => $e->getMessage(),
                'response_body' => $e->getMessage(),
                'error_message' => $e->getMessage(),
            ]));

            Log::error('CrmWhatsappService: error de red al enviar mensaje.', [
                'context' => $context,
                'number'  => $number,
                'error'   => $e->getMessage(),
            ]);

            return $this->failure('No se pudo enviar el mensaje de prueba.');
        }
    }

    private function failure(string $message): array
    {
        return [
            'success' => false,
            'message' => $message,
            'ready'   => false,
        ];
    }

    private function extractErrorMessage(mixed $json, string $body, int $status): string
    {
        if (is_array($json)) {
            foreach (['message', 'error', 'detail', 'msg'] as $key) {
                if (! empty($json[$key]) && is_string($json[$key])) {
                    return $json[$key];
                }
            }
        }

        $trimmed = trim($body);

        return $trimmed !== '' ? $trimmed : "HTTP {$status}";
    }

    public function logOutbound(array $data): void
    {
        $this->recordSend($data);
    }

    private function recordSend(array $data): void
    {
        if (Schema::hasTable('message_logs')) {
            try {
                $responseValue = $data['response'] ?? null;
                $responseText = is_string($responseValue)
                    ? $responseValue
                    : json_encode($responseValue);

                \Illuminate\Support\Facades\DB::table('message_logs')->insert([
                    'channel'         => 'crm_whatsapp',
                    'context'         => $data['context'] ?? null,
                    'event'           => $data['event'] ?? null,
                    'template_code'   => $data['template_code'] ?? null,
                    'template_id'     => $data['template_id'] ?? null,
                    'client_id'       => $data['client_id'] ?? null,
                    'installation_id' => $data['installation_id'] ?? null,
                    'prospect_id'     => $data['prospect_id'] ?? null,
                    'provider'        => $data['provider'] ?? null,
                    'recipient'       => $data['number'] ?? null,
                    'message'         => $data['message'] ?? null,
                    'status'          => $data['status'] ?? null,
                    'status_code'     => $data['status_code'] ?? null,
                    'response'        => $responseText,
                    'response_body'   => $data['response_body'] ?? $responseText,
                    'error_message'   => $data['error_message'] ?? null,
                    'sent_at'         => $data['sent_at'] ?? null,
                    'created_at'      => now(),
                    'updated_at'      => now(),
                ]);
            } catch (Throwable $e) {
                Log::warning('CrmWhatsappService: no se pudo guardar message_logs.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('CrmWhatsappService: envío registrado.', [
            'channel'       => 'crm_whatsapp',
            'context'       => $data['context'] ?? null,
            'template_code' => $data['template_code'] ?? null,
            'template_id'   => $data['template_id'] ?? null,
            'number'        => $data['number'] ?? null,
            'status'        => $data['status'] ?? null,
            'response'      => $data['response'] ?? null,
        ]);
    }
}
