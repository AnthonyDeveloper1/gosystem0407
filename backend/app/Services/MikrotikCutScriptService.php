<?php

namespace App\Services;

class MikrotikCutScriptService
{
    public function generate(array $params): array
    {
        $list = $this->sanitizeListName($params['address_list_morosos'] ?? 'MOROSOS_GO_SYSTEMS_V3');
        $empresa = trim((string) ($params['nombre_empresa'] ?? 'GO Systems'));
        $tenant = trim((string) ($params['codigo_empresa'] ?? 'tenant_default'));
        $modo = $params['modo_corte'] ?? 'bloquear_navegacion';
        $lan = trim((string) ($params['interfaz_lan'] ?? ''));
        $extra = trim((string) ($params['comentario'] ?? ''));

        $commentBase = "{$empresa} - GO Systems";
        $lines = [];

        $lines[] = '# ============================================';
        $lines[] = '# GO Systems - Script de corte MikroTik';
        $lines[] = "# Empresa: {$empresa}";
        $lines[] = "# Tenant: {$tenant}";
        $lines[] = "# Address-list: {$list}";
        $lines[] = '# ============================================';
        $lines[] = '# IMPORTANTE:';
        $lines[] = '# - No borrar estas reglas.';
        $lines[] = '# - GO Systems agregará o quitará IPs de esta address-list.';
        $lines[] = '# - El sistema NO borra usuarios PPPoE para suspender.';
        $lines[] = '# - Solo agrega IPs a la lista de morosos.';
        $lines[] = '';

        if ($extra !== '') {
            $lines[] = "# {$extra}";
            $lines[] = '';
        }

        $lines[] = '/ip firewall address-list';
        $lines[] = "add list=\"{$list}\" address=0.0.0.0 disabled=yes comment=\"{$commentBase} - lista morosos - no borrar\"";
        $lines[] = '';

        if ($modo === 'bloquear_navegacion') {
            $filterParts = ['chain=forward'];
            if ($lan !== '') {
                $filterParts[] = "in-interface=\"{$this->escapeRos($lan)}\"";
            }
            $filterParts[] = "src-address-list=\"{$list}\"";
            $filterParts[] = 'action=drop';
            $filterParts[] = "comment=\"{$commentBase} - bloquear clientes morosos\"";

            $lines[] = '/ip firewall filter';
            $lines[] = 'add ' . implode(' ', $filterParts);
            $lines[] = '';
        } elseif ($modo === 'solo_marcar') {
            $lines[] = '# Modo: solo address-list (sin regla firewall de bloqueo).';
            $lines[] = '# GO Systems agregará/quitará IPs en la lista configurada.';
            $lines[] = '';
        } elseif ($modo === 'redirigir_portal') {
            $lines[] = '# Próximamente: redirección a portal de pagos GO Systems';
            $lines[] = '# /ip firewall nat';
            $lines[] = '# add chain=dstnat src-address-list="' . $list . '" ... disabled=yes';
            $lines[] = '';
        }

        $lines[] = "# GO Systems solo agregará o quitará IPs de {$list}";
        $lines[] = '# Para suspender: agregar IP a address-list';
        $lines[] = '# Para reactivar: quitar IP de address-list';

        if ($lan === '' && $modo === 'bloquear_navegacion') {
            $lines[] = '';
            $lines[] = '# Opcional: agregue in-interface="bridge" o "LAN" si desea limitar la regla.';
        }

        $script = implode("\n", $lines);

        return [
            'script'               => $script,
            'filename'             => $this->filename($tenant, $list),
            'address_list_morosos' => $list,
            'modo_corte'           => $modo,
        ];
    }

    public function testCommands(string $addressList, string $ip): array
    {
        $list = $this->sanitizeListName($addressList);
        $ip = trim($ip);

        if ($ip === '' || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            throw new \InvalidArgumentException('IP de prueba IPv4 inválida.');
        }

        return [
            'agregar' => "/ip firewall address-list add list=\"{$list}\" address={$ip} comment=\"GO Systems - prueba de corte\"",
            'quitar'  => "/ip firewall address-list remove [find list=\"{$list}\" address={$ip}]",
        ];
    }

    private function sanitizeListName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return 'MOROSOS_GO_SYSTEMS_V3';
        }

        return preg_replace('/[^A-Za-z0-9_\-]/', '_', $name) ?: 'MOROSOS_GO_SYSTEMS_V3';
    }

    private function escapeRos(string $value): string
    {
        return str_replace('"', '\\"', $value);
    }

    private function filename(string $tenant, string $list): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_\-]/', '_', $tenant) ?: 'tenant';

        return "gosystems_corte_{$safe}.rsc";
    }
}
