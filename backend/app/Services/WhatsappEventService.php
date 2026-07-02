<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\MessageTemplate;
use App\Models\Prospect;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\CrmWhatsappPhoneValidator;
use App\Support\InstallationCode;
use App\Support\MessageTemplateRenderer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class WhatsappEventService
{
    public function __construct(
        private readonly CompanyProfileService $companyProfile,
    ) {}

    public const EVENT_INSTALLATION_CREATED = 'installation_created';

    public const EVENT_SALES_PROSPECT_CREATED = 'sales_prospect_created';

    public const EVENT_TECHNICIAN_ON_WAY = 'technician_on_way';

    public const EVENT_INSTALLATION_COMPLETED = 'installation_completed';

    public const EVENT_TICKET_CREATED = 'ticket_created';

    public const EVENT_TICKET_CLOSED = 'ticket_closed';

    public function __construct(
        private readonly CrmWhatsappSettingsService $crmSettingsService,
        private readonly CrmWhatsappService $crmWhatsappService,
        private readonly MessageTemplateService $messageTemplateService,
    ) {}

    public function dispatchSalesProspectCreated(Prospect $prospect): array
    {
        try {
            return $this->sendSalesProspectCreated($prospect);
        } catch (Throwable $e) {
            Log::error('WhatsappEventService: error inesperado en sales_prospect_created.', [
                'prospect_id' => $prospect->id,
                'error'       => $e->getMessage(),
            ]);

            return $this->result(
                sent: false,
                status: 'failed',
                reason: 'error interno',
                userMessage: 'Prospecto registrado, pero no se pudo enviar WhatsApp.',
            );
        }
    }

    /**
     * Preparado para cuando exista el estado "en camino" en el módulo técnico.
     */
    public function dispatchTechnicianOnWay(Client $client, Installation $installation): void
    {
        try {
            $this->sendClientInstallationEvent(
                self::EVENT_TECHNICIAN_ON_WAY,
                $client,
                $installation,
                preventDuplicate: true,
            );
        } catch (Throwable $e) {
            Log::error('WhatsappEventService: error inesperado en technician_on_way.', [
                'client_id'       => $client->id,
                'installation_id' => $installation->id,
                'error'           => $e->getMessage(),
            ]);
        }
    }

    public function dispatchInstallationCompleted(Client $client, Installation $installation): void
    {
        try {
            $this->sendClientInstallationEvent(
                self::EVENT_INSTALLATION_COMPLETED,
                $client,
                $installation,
                preventDuplicate: true,
            );
        } catch (Throwable $e) {
            Log::error('WhatsappEventService: error inesperado en installation_completed.', [
                'client_id'       => $client->id,
                'installation_id' => $installation->id,
                'error'           => $e->getMessage(),
            ]);
        }
    }

    public function dispatchTicketCreated(SupportTicket $ticket): array
    {
        try {
            return $this->sendTicketEvent(
                self::EVENT_TICKET_CREATED,
                $ticket,
                'Ticket registrado. WhatsApp enviado.',
                'Ticket registrado. WhatsApp no enviado',
            );
        } catch (Throwable $e) {
            Log::error('WhatsappEventService: error inesperado en ticket_created.', [
                'ticket_id' => $ticket->id,
                'error'     => $e->getMessage(),
            ]);

            return $this->result(
                sent: false,
                status: 'failed',
                reason: 'error interno',
                userMessage: 'Ticket registrado, pero no se pudo enviar WhatsApp.',
            );
        }
    }

    public function dispatchTicketClosed(SupportTicket $ticket): array
    {
        try {
            return $this->sendTicketEvent(
                self::EVENT_TICKET_CLOSED,
                $ticket,
                'Ticket cerrado. WhatsApp enviado.',
                'Ticket cerrado. WhatsApp no enviado',
            );
        } catch (Throwable $e) {
            Log::error('WhatsappEventService: error inesperado en ticket_closed.', [
                'ticket_id' => $ticket->id,
                'error'     => $e->getMessage(),
            ]);

            return $this->result(
                sent: false,
                status: 'failed',
                reason: 'error interno',
                userMessage: 'Ticket cerrado, pero no se pudo enviar WhatsApp.',
            );
        }
    }

    public function dispatchInstallationCreated(Client $client, Installation $installation): array
    {
        try {
            return $this->sendInstallationCreated($client, $installation);
        } catch (Throwable $e) {
            Log::error('WhatsappEventService: error inesperado en installation_created.', [
                'client_id'        => $client->id,
                'installation_id'  => $installation->id,
                'error'            => $e->getMessage(),
            ]);

            return $this->result(
                sent: false,
                status: 'failed',
                reason: 'error interno',
                userMessage: 'Instalación creada. WhatsApp no enviado: error interno.',
            );
        }
    }

    private function sendSalesProspectCreated(Prospect $prospect): array
    {
        $event = self::EVENT_SALES_PROSPECT_CREATED;
        $crm = $this->crmSettingsService->get();

        if (! $crm->active) {
            $this->logSkippedProspect($event, $prospect, null, 'CRM WhatsApp inactivo.');

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'CRM WhatsApp inactivo',
                userMessage: 'Prospecto registrado. WhatsApp no enviado: CRM WhatsApp inactivo.',
            );
        }

        $template = $this->messageTemplateService->findActiveByEvent($event);
        if (! $template) {
            $this->logSkippedProspect($event, $prospect, null, 'No hay plantilla activa para sales_prospect_created.');

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'sin plantilla activa',
                userMessage: 'Prospecto registrado. WhatsApp no enviado: no hay plantilla activa.',
            );
        }

        if (empty($crm->endpoint_api) || ! $crm->hasApiToken()) {
            $this->logSkippedProspect($event, $prospect, $template, 'CRM WhatsApp sin endpoint o token configurado.');

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'CRM sin configurar',
                userMessage: 'Prospecto registrado. WhatsApp no enviado: CRM WhatsApp incompleto.',
            );
        }

        $variables = $this->buildProspectVariables($prospect, $crm);
        $message = MessageTemplateRenderer::render($template->content, $variables);

        $prospectPhoneValid = CrmWhatsappPhoneValidator::isValid($prospect->celular);
        $provider = $crm->provider_name ?: 'wificorcloud';

        if ($crm->test_mode) {
            if (empty($crm->test_phone)) {
                $this->logSkippedProspect($event, $prospect, $template, 'Número de prueba no configurado en CRM WhatsApp.');

                return $this->result(
                    sent: false,
                    status: 'skipped',
                    reason: 'sin número de prueba',
                    userMessage: 'Prospecto registrado. WhatsApp no enviado: falta número de prueba en CRM.',
                );
            }

            if (! $prospectPhoneValid) {
                Log::warning('WhatsappEventService: prospecto sin celular válido; envío en modo prueba al número configurado.', [
                    'prospect_id' => $prospect->id,
                    'celular'     => $prospect->celular,
                ]);
            }

            $destination = $crm->test_phone;
        } else {
            if (! $prospectPhoneValid) {
                $this->logSkippedProspect($event, $prospect, $template, 'Celular del prospecto no válido para WhatsApp.', $message);

                return $this->result(
                    sent: false,
                    status: 'skipped',
                    reason: 'celular del prospecto no válido',
                    userMessage: 'Prospecto registrado. WhatsApp no enviado: celular del prospecto no válido.',
                );
            }

            $destination = $prospect->celular;
        }

        $sendResult = $this->crmWhatsappService->sendTextMessage(
            $crm,
            $destination,
            $message,
            'event:' . $event,
            [
                'event'         => $event,
                'template_id'   => $template->id,
                'template_code' => $template->code,
                'prospect_id'   => $prospect->id,
                'provider'      => $provider,
            ],
        );

        if ($sendResult['success'] ?? false) {
            return $this->result(
                sent: true,
                status: 'sent',
                reason: null,
                userMessage: 'Prospecto registrado. WhatsApp enviado.',
            );
        }

        return $this->result(
            sent: false,
            status: 'failed',
            reason: 'fallo del proveedor',
            userMessage: 'Prospecto registrado. WhatsApp no enviado: fallo del proveedor.',
        );
    }

    private function sendInstallationCreated(Client $client, Installation $installation): array
    {
        return $this->sendClientInstallationEvent(
            self::EVENT_INSTALLATION_CREATED,
            $client,
            $installation,
            preventDuplicate: false,
            successUserMessage: 'Instalación creada. WhatsApp enviado.',
            failurePrefix: 'Instalación creada. WhatsApp no enviado',
        );
    }

    private function sendClientInstallationEvent(
        string $event,
        Client $client,
        Installation $installation,
        bool $preventDuplicate = false,
        ?string $successUserMessage = null,
        ?string $failurePrefix = null,
    ): array {
        if ($preventDuplicate && $this->installationWhatsappAlreadySent($installation, $event)) {
            Log::info('WhatsappEventService: evento de instalación ya enviado, se omite.', [
                'event'           => $event,
                'installation_id' => $installation->id,
            ]);

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'ya enviado',
                userMessage: null,
            );
        }

        $crm = $this->crmSettingsService->get();
        $failureLabel = $failurePrefix ?? 'WhatsApp no enviado';

        if (! $crm->active) {
            $this->logSkipped($event, $client, $installation, null, 'CRM WhatsApp inactivo.');

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'CRM WhatsApp inactivo',
                userMessage: $successUserMessage ? "{$failureLabel}: CRM WhatsApp inactivo." : null,
            );
        }

        $template = $this->messageTemplateService->findActiveByEvent($event);
        if (! $template) {
            $this->logSkipped($event, $client, $installation, null, "No hay plantilla activa para {$event}.");

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'sin plantilla activa',
                userMessage: $successUserMessage ? "{$failureLabel}: no hay plantilla activa." : null,
            );
        }

        if (empty($crm->endpoint_api) || ! $crm->hasApiToken()) {
            $this->logSkipped($event, $client, $installation, $template, 'CRM WhatsApp sin endpoint o token configurado.');

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'CRM sin configurar',
                userMessage: $successUserMessage ? "{$failureLabel}: CRM WhatsApp incompleto." : null,
            );
        }

        $variables = $this->buildInstallationVariables($client, $installation, $crm);
        $message = MessageTemplateRenderer::render($template->content, $variables);

        $clientPhoneValid = CrmWhatsappPhoneValidator::isValid($client->telefono_1);
        $provider = $crm->provider_name ?: 'wificorcloud';

        if ($crm->test_mode) {
            if (empty($crm->test_phone)) {
                $this->logSkipped($event, $client, $installation, $template, 'Número de prueba no configurado en CRM WhatsApp.');

                return $this->result(
                    sent: false,
                    status: 'skipped',
                    reason: 'sin número de prueba',
                    userMessage: $successUserMessage ? "{$failureLabel}: falta número de prueba en CRM." : null,
                );
            }

            if (! $clientPhoneValid) {
                Log::warning('WhatsappEventService: cliente sin celular válido; envío en modo prueba al número configurado.', [
                    'client_id'       => $client->id,
                    'installation_id' => $installation->id,
                    'telefono_1'      => $client->telefono_1,
                    'event'           => $event,
                ]);
            }

            $destination = $crm->test_phone;
        } else {
            if (! $clientPhoneValid) {
                $this->logSkipped($event, $client, $installation, $template, 'Celular del cliente no válido para WhatsApp.', $message);

                return $this->result(
                    sent: false,
                    status: 'skipped',
                    reason: 'celular del cliente no válido',
                    userMessage: $successUserMessage ? "{$failureLabel}: celular del cliente no válido." : null,
                );
            }

            $destination = $client->telefono_1;
        }

        $sendResult = $this->crmWhatsappService->sendTextMessage(
            $crm,
            $destination,
            $message,
            'event:' . $event,
            [
                'event'            => $event,
                'template_id'      => $template->id,
                'template_code'    => $template->code,
                'client_id'        => $client->id,
                'installation_id'  => $installation->id,
                'provider'         => $provider,
            ],
        );

        if ($sendResult['success'] ?? false) {
            $this->markInstallationWhatsappSent($installation, $event);

            return $this->result(
                sent: true,
                status: 'sent',
                reason: null,
                userMessage: $successUserMessage,
            );
        }

        return $this->result(
            sent: false,
            status: 'failed',
            reason: 'fallo del proveedor',
            userMessage: $successUserMessage ? "{$failureLabel}: fallo del proveedor." : null,
        );
    }

    private function installationWhatsappAlreadySent(Installation $installation, string $event): bool
    {
        if (Schema::hasTable('message_logs')) {
            $sent = DB::table('message_logs')
                ->where('installation_id', $installation->id)
                ->where('event', $event)
                ->where('status', 'sent')
                ->exists();

            if ($sent) {
                return true;
            }
        }

        $wizard = $installation->wizard_data ?? [];

        return (bool) (($wizard['whatsapp_sent'][$event] ?? false));
    }

    private function markInstallationWhatsappSent(Installation $installation, string $event): void
    {
        $wizard = $installation->wizard_data ?? [];
        if (! isset($wizard['whatsapp_sent']) || ! is_array($wizard['whatsapp_sent'])) {
            $wizard['whatsapp_sent'] = [];
        }

        $wizard['whatsapp_sent'][$event] = now()->toIso8601String();
        $installation->update(['wizard_data' => $wizard]);
    }

    private function buildProspectVariables(Prospect $prospect, $crm): array
    {
        $prospect->loadMissing('registeredBy:id,name,phone,dni');

        $supportPhone = $this->resolveSupportPhone($crm);
        $nombreCompleto = trim("{$prospect->nombres} {$prospect->apellidos}");
        $vendedora = $prospect->registeredBy;

        return [
            '{CLIENTE_NOMBRE}'      => $nombreCompleto,
            '{CLIENTE_DNI}'         => (string) $prospect->dni,
            '{CLIENTE_CELULAR}'     => (string) ($prospect->celular ?? ''),
            '{DIRECCION}'           => (string) ($prospect->direccion ?? ''),
            '{EMPRESA}'             => $this->companyProfile->companyName(),
            '{SOPORTE_WA}'          => $supportPhone,
            '{VENDEDORA_NOMBRE}'    => (string) ($vendedora?->name ?? 'Equipo comercial'),
            '{VENDEDORA_CELULAR}'   => $this->resolveVendedoraCelular($vendedora, $supportPhone),
        ];
    }

    private function resolveVendedoraCelular(?User $vendedora, string $supportPhone): string
    {
        $phone = trim((string) ($vendedora?->phone ?? ''));

        if ($phone !== '' && $this->isStaffPhoneUsable($phone, $vendedora?->dni)) {
            return $phone;
        }

        if ($supportPhone !== '') {
            return $supportPhone;
        }

        return 'No registrado';
    }

    private function isStaffPhoneUsable(string $phone, ?string $dni): bool
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $dniDigits = preg_replace('/\D+/', '', (string) $dni) ?? '';

        if ($digits === '' || ($dniDigits !== '' && $digits === $dniDigits)) {
            return false;
        }

        return CrmWhatsappPhoneValidator::isValid($phone);
    }

    private function sendTicketEvent(
        string $event,
        SupportTicket $ticket,
        ?string $successUserMessage = null,
        ?string $failurePrefix = null,
    ): array {
        $ticket->loadMissing('client');
        $client = $ticket->client;

        if (! $client) {
            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'sin cliente',
                userMessage: $successUserMessage ? "{$failurePrefix}: sin cliente." : null,
            );
        }

        $crm = $this->crmSettingsService->get();
        $failureLabel = $failurePrefix ?? 'WhatsApp no enviado';

        if (! $crm->active) {
            $this->logSkippedTicket($event, $ticket, $client, null, 'CRM WhatsApp inactivo.');

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'CRM WhatsApp inactivo',
                userMessage: $successUserMessage ? "{$failureLabel}: CRM WhatsApp inactivo." : null,
            );
        }

        $template = $this->messageTemplateService->findActiveByEvent($event);
        if (! $template) {
            $this->logSkippedTicket($event, $ticket, $client, null, "No hay plantilla activa para {$event}.");

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'sin plantilla activa',
                userMessage: $successUserMessage ? "{$failureLabel}: no hay plantilla activa." : null,
            );
        }

        if (empty($crm->endpoint_api) || ! $crm->hasApiToken()) {
            $this->logSkippedTicket($event, $ticket, $client, $template, 'CRM WhatsApp sin endpoint o token configurado.');

            return $this->result(
                sent: false,
                status: 'skipped',
                reason: 'CRM sin configurar',
                userMessage: $successUserMessage ? "{$failureLabel}: CRM WhatsApp incompleto." : null,
            );
        }

        $phone = $ticket->telefono_contacto ?: $client->telefono_1;
        $variables = $this->buildTicketVariables($ticket, $client, $crm);
        $message = MessageTemplateRenderer::render($template->content, $variables);
        $clientPhoneValid = CrmWhatsappPhoneValidator::isValid($phone);
        $provider = $crm->provider_name ?: 'wificorcloud';

        if ($crm->test_mode) {
            if (empty($crm->test_phone)) {
                $this->logSkippedTicket($event, $ticket, $client, $template, 'Número de prueba no configurado en CRM WhatsApp.');

                return $this->result(
                    sent: false,
                    status: 'skipped',
                    reason: 'sin número de prueba',
                    userMessage: $successUserMessage ? "{$failureLabel}: falta número de prueba en CRM." : null,
                );
            }
            $destination = $crm->test_phone;
        } else {
            if (! $clientPhoneValid) {
                $this->logSkippedTicket($event, $ticket, $client, $template, 'Celular del cliente no válido para WhatsApp.', $message);

                return $this->result(
                    sent: false,
                    status: 'skipped',
                    reason: 'celular del cliente no válido',
                    userMessage: $successUserMessage ? "{$failureLabel}: celular del cliente no válido." : null,
                );
            }
            $destination = $phone;
        }

        $sendResult = $this->crmWhatsappService->sendTextMessage(
            $crm,
            $destination,
            $message,
            'event:' . $event,
            [
                'event'         => $event,
                'template_id'   => $template->id,
                'template_code' => $template->code,
                'client_id'     => $client->id,
                'ticket_id'     => $ticket->id,
                'provider'      => $provider,
            ],
        );

        if ($sendResult['success'] ?? false) {
            return $this->result(
                sent: true,
                status: 'sent',
                reason: null,
                userMessage: $successUserMessage,
            );
        }

        return $this->result(
            sent: false,
            status: 'failed',
            reason: 'fallo del proveedor',
            userMessage: $successUserMessage ? "{$failureLabel}: fallo del proveedor." : null,
        );
    }

    private function buildTicketVariables(SupportTicket $ticket, Client $client, $crm): array
    {
        $supportPhone = $this->resolveSupportPhone($crm);

        return [
            '{CLIENTE_NOMBRE}'  => $client->nombre_completo,
            '{CLIENTE_DNI}'     => (string) $client->dni,
            '{CLIENTE_CELULAR}' => (string) ($ticket->telefono_contacto ?? $client->telefono_1 ?? ''),
            '{DIRECCION}'       => (string) ($client->direccion ?? ''),
            '{EMPRESA}'         => $this->companyProfile->companyName(),
            '{SOPORTE_WA}'      => $supportPhone,
            '{TICKET_ID}'       => $ticket->numero,
            '{TIPO_TICKET}'     => SupportTicket::tipoLabel($ticket->tipo),
            '{ESTADO_TICKET}'   => SupportTicket::estadoLabel($ticket->estado),
        ];
    }

    private function logSkippedTicket(
        string $event,
        SupportTicket $ticket,
        Client $client,
        ?MessageTemplate $template,
        string $errorMessage,
        ?string $message = null,
    ): void {
        $this->crmWhatsappService->logOutbound([
            'context'       => 'event:' . $event,
            'event'         => $event,
            'template_id'   => $template?->id,
            'template_code' => $template?->code,
            'client_id'     => $client->id,
            'number'        => null,
            'message'       => $message,
            'status'        => 'skipped',
            'error_message' => $errorMessage,
            'provider'      => null,
            'metadata'      => ['ticket_id' => $ticket->id],
        ]);
    }

    private function buildInstallationVariables(Client $client, Installation $installation, $crm): array
    {
        $installation->loadMissing(['tecnico:id,name', 'user:id,name']);

        $fecha = $installation->fechaProgramada();
        $fechaInstalacion = $fecha
            ? $fecha->format('d/m/Y')
            : 'Por coordinar';

        $supportPhone = $this->resolveSupportPhone($crm);

        $tecnico = $installation->tecnico ?? $installation->user;

        return [
            '{CLIENTE_NOMBRE}'        => $client->nombre_completo,
            '{CLIENTE_DNI}'           => (string) $client->dni,
            '{CLIENTE_CELULAR}'       => (string) ($client->telefono_1 ?? ''),
            '{DIRECCION}'             => (string) ($client->direccion ?? ''),
            '{FECHA_INSTALACION}'     => $fechaInstalacion,
            '{TURNO_INSTALACION}'     => Installation::turnoLabel($installation->turno_instalacion),
            '{TECNICO_NOMBRE}'        => (string) ($tecnico?->name ?? 'Por asignar'),
            '{ORDEN_INSTALACION_ID}'  => $installation->ot_code
                ?? InstallationCode::legacyClientCode($client),
            '{EMPRESA}'               => $this->companyProfile->companyName(),
            '{SOPORTE_WA}'            => $supportPhone,
        ];
    }

    private function resolveSupportPhone($crm): string
    {
        $phone = trim($this->companyProfile->supportPhone());

        if ($phone !== '') {
            return $phone;
        }

        return (string) ($crm->test_phone ?? '');
    }

    private function logSkippedProspect(
        string $event,
        Prospect $prospect,
        ?MessageTemplate $template,
        string $errorMessage,
        ?string $message = null,
    ): void {
        $this->crmWhatsappService->logOutbound([
            'context'       => 'event:' . $event,
            'event'         => $event,
            'template_id'   => $template?->id,
            'template_code' => $template?->code,
            'prospect_id'   => $prospect->id,
            'number'        => null,
            'message'       => $message,
            'status'        => 'skipped',
            'error_message' => $errorMessage,
            'provider'      => null,
        ]);
    }

    private function logSkipped(
        string $event,
        Client $client,
        Installation $installation,
        ?MessageTemplate $template,
        string $errorMessage,
        ?string $message = null,
    ): void {
        $this->crmWhatsappService->logOutbound([
            'context'         => 'event:' . $event,
            'event'           => $event,
            'template_id'     => $template?->id,
            'template_code'   => $template?->code,
            'client_id'       => $client->id,
            'installation_id' => $installation->id,
            'number'          => null,
            'message'         => $message,
            'status'          => 'skipped',
            'error_message'   => $errorMessage,
            'provider'        => null,
        ]);
    }

    private function result(bool $sent, string $status, ?string $reason, string $userMessage): array
    {
        return [
            'sent'         => $sent,
            'status'       => $status,
            'reason'       => $reason,
            'user_message' => $userMessage,
        ];
    }
}
