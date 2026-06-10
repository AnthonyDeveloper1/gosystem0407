<?php

namespace App\Services;

use App\Models\MessageTemplate;
use App\Support\MessageTemplateRenderer;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class MessageTemplateService
{
    public function __construct(
        private readonly CrmWhatsappSettingsService $crmSettingsService,
        private readonly CrmWhatsappService $crmWhatsappService,
    ) {}

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const EVENTS = [
        'sales_prospect_created',
        'installation_created',
        'installation_scheduled',
        'technician_on_way',
        'installation_completed',
        'ticket_created',
        'ticket_closed',
        'invoice_created',
        'payment_reminder',
        'service_cut_warning',
        'client_activated',
    ];

    public function findActiveByEvent(string $event): ?MessageTemplate
    {
        $this->ensureEventTemplate($event);

        return MessageTemplate::query()
            ->where('event', $event)
            ->where('active', true)
            ->orderByRaw('sort_order IS NULL, sort_order ASC')
            ->orderBy('id')
            ->first();
    }

    public function list(): Collection
    {
        $this->ensureDefaults();

        return MessageTemplate::query()
            ->orderByRaw('sort_order IS NULL, sort_order ASC')
            ->orderBy('name')
            ->get()
            ->map(fn (MessageTemplate $template) => $this->format($template));
    }

    public function find(int $id): MessageTemplate
    {
        $template = MessageTemplate::query()->find($id);

        if (! $template) {
            throw new InvalidArgumentException('Plantilla no encontrada.');
        }

        return $template;
    }

    public function format(MessageTemplate $template): array
    {
        return [
            'id'                  => $template->id,
            'code'                => $template->code,
            'name'                => $template->name,
            'event'               => $template->event,
            'channel'             => $template->channel,
            'content'             => $template->content,
            'active'              => (bool) $template->active,
            'description'         => $template->description,
            'available_variables' => $template->available_variables ?? [],
            'sort_order'          => $template->sort_order,
            'updated_at'          => $template->updated_at?->toIso8601String(),
            'created_at'          => $template->created_at?->toIso8601String(),
        ];
    }

    public function create(array $data): MessageTemplate
    {
        $payload = $this->validatedPayload($data);

        return MessageTemplate::create($payload);
    }

    public function update(MessageTemplate $template, array $data): MessageTemplate
    {
        $payload = $this->validatedPayload($data, $template);

        $template->update($payload);

        return $template->fresh();
    }

    public function setActive(MessageTemplate $template, bool $active): MessageTemplate
    {
        $template->update(['active' => $active]);

        return $template->fresh();
    }

    public function meta(): array
    {
        return [
            'events' => collect(self::EVENTS)->map(fn (string $event) => [
                'value' => $event,
                'label' => $this->eventLabel($event),
            ])->values()->all(),
            'variable_groups' => $this->variableGroups(),
            'sample_variables' => MessageTemplateRenderer::sampleVariables(),
        ];
    }

    public function preview(MessageTemplate $template, ?string $contentOverride = null): array
    {
        $content = trim($contentOverride ?? $template->content);

        if ($content === '') {
            throw new InvalidArgumentException('El contenido de la plantilla está vacío.');
        }

        return [
            'template_id'   => $template->id,
            'template_code' => $template->code,
            'content_raw'   => $content,
            'content'       => MessageTemplateRenderer::render($content),
            'variables'     => MessageTemplateRenderer::sampleVariables(),
        ];
    }

    public function sendTest(MessageTemplate $template, ?string $contentOverride = null): array
    {
        $crm = $this->crmSettingsService->get();

        if (! $crm->active) {
            return $this->sendFailure('Active la integración CRM WhatsApp en Tokens / APIs externas.');
        }

        if (empty($crm->endpoint_api) || ! $crm->hasApiToken()) {
            return $this->sendFailure('Configure el endpoint y token en CRM WhatsApp antes de enviar la prueba.');
        }

        if (empty($crm->test_phone)) {
            return $this->sendFailure('Configure el número de prueba en CRM WhatsApp.');
        }

        $content = trim($contentOverride ?? $template->content);
        if ($content === '') {
            return $this->sendFailure('El contenido de la plantilla está vacío.');
        }

        $rendered = MessageTemplateRenderer::render($content);

        $result = $this->crmWhatsappService->sendTextMessage(
            $crm,
            $crm->test_phone,
            $rendered,
            'template_test:' . $template->code,
            [
                'template_id'   => $template->id,
                'template_code' => $template->code,
            ],
        );

        $preview = [
            'template_id'    => $template->id,
            'template_code'  => $template->code,
            'template_name'  => $template->name,
            'content_raw'    => $content,
            'content'        => $rendered,
            'recipient'      => $crm->test_phone,
        ];

        if ($result['success']) {
            return [
                'success' => true,
                'message' => 'Plantilla enviada al número de prueba correctamente.',
                'preview' => $preview,
            ];
        }

        return [
            'success' => false,
            'message' => $result['message'] ?? 'No se pudo enviar la plantilla de prueba.',
            'preview' => $preview,
        ];
    }

    private function sendFailure(string $message): array
    {
        return [
            'success' => false,
            'message' => $message,
        ];
    }

    private function validatedPayload(array $data, ?MessageTemplate $existing = null): array
    {
        $code = array_key_exists('code', $data)
            ? strtolower(trim((string) $data['code']))
            : (string) ($existing?->code ?? '');

        $name = array_key_exists('name', $data)
            ? trim((string) $data['name'])
            : (string) ($existing?->name ?? '');

        $content = array_key_exists('content', $data)
            ? trim((string) $data['content'])
            : (string) ($existing?->content ?? '');

        if ($code === '') {
            throw new InvalidArgumentException('El código interno es obligatorio.');
        }

        if (! preg_match('/^[a-z0-9_]+$/', $code)) {
            throw new InvalidArgumentException('El código solo puede contener letras minúsculas, números y guiones bajos.');
        }

        if ($name === '') {
            throw new InvalidArgumentException('El nombre de la plantilla es obligatorio.');
        }

        if ($content === '') {
            throw new InvalidArgumentException('El contenido del mensaje es obligatorio.');
        }

        $event = $this->nullableString($data['event'] ?? null);
        if ($event !== null && ! in_array($event, self::EVENTS, true)) {
            throw new InvalidArgumentException('El evento asociado no es válido.');
        }

        $codeExists = MessageTemplate::query()
            ->where('code', $code)
            ->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))
            ->exists();

        if ($codeExists) {
            throw new InvalidArgumentException('Ya existe una plantilla con ese código interno.');
        }

        return [
            'code'                => $code,
            'name'                => $name,
            'event'               => $event,
            'channel'             => self::CHANNEL_WHATSAPP,
            'content'             => $content,
            'active'              => array_key_exists('active', $data) ? (bool) $data['active'] : ($existing?->active ?? true),
            'description'         => $this->nullableString($data['description'] ?? ($existing?->description)),
            'available_variables' => $this->normalizeVariables($data['available_variables'] ?? ($existing?->available_variables ?? [])),
            'sort_order'          => array_key_exists('sort_order', $data)
                ? ($data['sort_order'] === null || $data['sort_order'] === '' ? null : (int) $data['sort_order'])
                : $existing?->sort_order,
        ];
    }

    private function ensureDefaults(): void
    {
        if (MessageTemplate::query()->exists()) {
            return;
        }

        // La migración de seed crea las plantillas por defecto; este respaldo evita pantalla vacía.
        foreach ($this->defaultTemplates() as $row) {
            MessageTemplate::create($row);
        }
    }

    private function ensureEventTemplate(string $event): void
    {
        foreach ($this->defaultTemplates() as $row) {
            if (($row['event'] ?? null) !== $event) {
                continue;
            }

            $exists = MessageTemplate::query()->where('code', $row['code'])->exists();
            if ($exists) {
                return;
            }

            MessageTemplate::create($row);

            return;
        }
    }

    private function defaultTemplates(): array
    {
        return [
            [
                'code'                => 'preregistro_recibido',
                'name'                => 'Pre-registro recibido',
                'event'               => 'sales_prospect_created',
                'channel'             => self::CHANNEL_WHATSAPP,
                'content'             => "Hola {CLIENTE_NOMBRE}, tu pre-registro en GO! Fibra Óptica fue recibido correctamente 🩷\n\nTu solicitud está en proceso de validación.\n\n👩‍💼 Asesora: {VENDEDORA_NOMBRE}\n📲 Celular: {VENDEDORA_CELULAR}",
                'active'              => false,
                'description'         => 'Confirma al cliente que su pre-registro fue recibido y está en validación.',
                'available_variables' => [
                    '{CLIENTE_NOMBRE}',
                    '{CLIENTE_DNI}',
                    '{CLIENTE_CELULAR}',
                    '{DIRECCION}',
                    '{EMPRESA}',
                    '{SOPORTE_WA}',
                    '{VENDEDORA_NOMBRE}',
                    '{VENDEDORA_CELULAR}',
                ],
                'sort_order'          => 5,
            ],
            [
                'code'                => 'tecnico_en_camino',
                'name'                => 'Técnico en camino',
                'event'               => 'technician_on_way',
                'channel'             => self::CHANNEL_WHATSAPP,
                'content'             => "Hola {CLIENTE_NOMBRE}, te saludamos de GO! Fibra Óptica 🩷\n\nNuestro técnico {TECNICO_NOMBRE} está en camino para realizar tu instalación.\n\n📍 Dirección: {DIRECCION}\n\nPor favor, mantente atento a su llamada o mensaje.\n\n📲 Soporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Notifica al cliente que el técnico va en camino a la instalación.',
                'available_variables' => [
                    '{CLIENTE_NOMBRE}',
                    '{DIRECCION}',
                    '{TECNICO_NOMBRE}',
                    '{SOPORTE_WA}',
                    '{EMPRESA}',
                ],
                'sort_order'          => 15,
            ],
            [
                'code'                => 'instalacion_finalizada',
                'name'                => 'Instalación finalizada',
                'event'               => 'installation_completed',
                'channel'             => self::CHANNEL_WHATSAPP,
                'content'             => "Hola {CLIENTE_NOMBRE}, tu instalación de GO! Fibra Óptica fue finalizada correctamente 🩷\n\nGracias por confiar en nosotros.\n\n📲 Soporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Confirma al cliente que la instalación fue finalizada.',
                'available_variables' => [
                    '{CLIENTE_NOMBRE}',
                    '{SOPORTE_WA}',
                    '{EMPRESA}',
                    '{TECNICO_NOMBRE}',
                ],
                'sort_order'          => 16,
            ],
            [
                'code'                => 'instalacion_creada',
                'name'                => 'Instalación creada',
                'event'               => 'installation_created',
                'channel'             => self::CHANNEL_WHATSAPP,
                'content'             => "Hola {CLIENTE_NOMBRE}, tu instalación está programada en {EMPRESA}.\n\n📅 Fecha: {FECHA_INSTALACION}\n🕐 Turno: {TURNO_INSTALACION}\n\nEl técnico se comunicará contigo antes de ir.\nSoporte: {SOPORTE_WA}",
                'active'              => false,
                'description'         => 'Notifica al cliente la fecha y turno de instalación (sin horario exacto).',
                'available_variables' => ['{CLIENTE_NOMBRE}', '{EMPRESA}', '{FECHA_INSTALACION}', '{TURNO_INSTALACION}', '{SOPORTE_WA}'],
                'sort_order'          => 10,
            ],
            [
                'code'                => 'ticket_creado',
                'name'                => 'Ticket creado',
                'event'               => 'ticket_created',
                'channel'             => self::CHANNEL_WHATSAPP,
                'content'             => "Hola {CLIENTE_NOMBRE}, hemos registrado tu ticket N.º {TICKET_ID} por: {TIPO_TICKET}.\n\nNuestro equipo revisará tu caso y te mantendremos informado.\nSoporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Confirma al cliente la creación de un ticket de atención.',
                'available_variables' => ['{CLIENTE_NOMBRE}', '{TICKET_ID}', '{TIPO_TICKET}', '{SOPORTE_WA}'],
                'sort_order'          => 20,
            ],
            [
                'code'                => 'factura_generada',
                'name'                => 'Factura generada',
                'event'               => 'invoice_created',
                'channel'             => self::CHANNEL_WHATSAPP,
                'content'             => "Hola {CLIENTE_NOMBRE}, se generó tu recibo N.º {FACTURA_ID} por S/ {TOTAL}.\n\nFecha de vencimiento: {FECHA_VENCIMIENTO}\nPuedes revisar tus medios de pago en nuestra web.\nSoporte: {SOPORTE_WA}",
                'active'              => true,
                'description'         => 'Informa al cliente sobre una nueva factura generada.',
                'available_variables' => ['{CLIENTE_NOMBRE}', '{FACTURA_ID}', '{TOTAL}', '{FECHA_VENCIMIENTO}', '{SOPORTE_WA}'],
                'sort_order'          => 30,
            ],
        ];
    }

    private function variableGroups(): array
    {
        return [
            [
                'label'     => 'Generales',
                'variables' => [
                    '{CLIENTE_NOMBRE}',
                    '{CLIENTE_DNI}',
                    '{CLIENTE_CELULAR}',
                    '{DIRECCION}',
                    '{EMPRESA}',
                    '{SOPORTE_WA}',
                ],
            ],
            [
                'label'     => 'Instalaciones',
                'variables' => [
                    '{FECHA_INSTALACION}',
                    '{TURNO_INSTALACION}',
                    '{TECNICO_NOMBRE}',
                    '{ORDEN_INSTALACION_ID}',
                ],
            ],
            [
                'label'     => 'Facturación',
                'variables' => [
                    '{FACTURA_ID}',
                    '{TOTAL}',
                    '{FECHA_VENCIMIENTO}',
                    '{DETALLE_DEUDA}',
                ],
            ],
            [
                'label'     => 'Tickets',
                'variables' => [
                    '{TICKET_ID}',
                    '{TIPO_TICKET}',
                    '{ESTADO_TICKET}',
                    '{TECNICO_NOMBRE}',
                ],
            ],
            [
                'label'     => 'Ventas',
                'variables' => [
                    '{VENDEDORA_NOMBRE}',
                    '{VENDEDORA_CELULAR}',
                ],
            ],
        ];
    }

    private function eventLabel(string $event): string
    {
        return match ($event) {
            'sales_prospect_created' => 'Pre-registro recibido',
            'installation_created'   => 'Instalación creada',
            'installation_scheduled' => 'Instalación programada',
            'technician_on_way'      => 'Técnico en camino',
            'installation_completed' => 'Instalación finalizada',
            'ticket_created'         => 'Ticket creado',
            'ticket_closed'          => 'Ticket cerrado',
            'invoice_created'        => 'Factura generada',
            'payment_reminder'       => 'Recordatorio de pago',
            'service_cut_warning'    => 'Aviso de corte',
            'client_activated'       => 'Cliente activado',
            default                  => $event,
        };
    }

    private function normalizeVariables(mixed $variables): array
    {
        if (! is_array($variables)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(function ($item) {
            $value = trim((string) $item);
            if ($value === '') {
                return null;
            }

            return str_starts_with($value, '{') ? $value : '{' . strtoupper($value) . '}';
        }, $variables))));
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }
}
