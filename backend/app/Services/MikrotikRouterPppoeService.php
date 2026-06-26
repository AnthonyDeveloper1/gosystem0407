<?php

namespace App\Services;

use App\Models\MikrotikRouter;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use RouterOS\Client;
use RouterOS\Query;
use RuntimeException;

/**
 * PPPoE and suspension operations against a specific MikrotikRouter record.
 */
class MikrotikRouterPppoeService
{
    public const DEFAULT_CORTE_LIST = 'MOROSOS_GO_SYSTEMS_V3';

    public function corteAddressListName(): string
    {
        return app(CutSettingsService::class)->addressListName();
    }

    public function secretExists(MikrotikRouter $router, string $username): bool
    {
        if ($this->isMock($router)) {
            return false;
        }

        return $this->findSecret($router, $username) !== null;
    }

    /**
     * @return array{success: bool, username: string, profile: string, mock?: bool}
     */
    public function createPppoeSecret(
        MikrotikRouter $router,
        string $username,
        string $password,
        string $profile,
        ?string $remoteAddress = null,
        ?string $comment = null,
    ): array {
        if ($this->secretExists($router, $username)) {
            throw new RuntimeException("El usuario PPPoE '{$username}' ya existe en el router.");
        }

        if ($this->isMock($router)) {
            Log::info('MikroTik mock: PPPoE secret created', [
                'router_id' => $router->id,
                'username'  => $username,
                'profile'   => $profile,
                'remote'    => $remoteAddress,
            ]);

            return [
                'success'  => true,
                'username' => $username,
                'profile'  => $profile,
                'mock'     => true,
            ];
        }

        $params = [
            'name'     => $username,
            'password' => $password,
            'service'  => 'pppoe',
            'profile'  => $profile,
            'disabled' => 'false',
        ];

        if ($remoteAddress) {
            $params['remote-address'] = $remoteAddress;
        }

        $comment = $this->normalizeComment($comment);
        if ($comment !== null) {
            $params['comment'] = $comment;
        }

        $this->sendCommand($router, '/ppp/secret/add', $params);

        return [
            'success'  => true,
            'username' => $username,
            'profile'  => $profile,
        ];
    }

    public function deletePppoeSecret(MikrotikRouter $router, string $username): array
    {
        $username = trim($username);
        if ($username === '') {
            throw new RuntimeException('Usuario PPPoE vacío.');
        }

        Log::info('MikroTik: iniciando eliminación PPPoE', [
            'router_id'   => $router->id,
            'router_host' => $router->host ?: '(mock)',
            'username'    => $username,
        ]);

        if ($this->isMock($router)) {
            Log::info('MikroTik mock: PPPoE secret deleted', ['router_id' => $router->id, 'username' => $username]);

            return [
                'success'        => true,
                'username'       => $username,
                'deleted'        => true,
                'not_found'      => false,
                'active_removed' => false,
                'mock'           => true,
            ];
        }

        $secret = $this->findSecret($router, $username);
        if (! $secret) {
            Log::info('MikroTik: PPPoE no encontrado', ['router_id' => $router->id, 'username' => $username]);

            return [
                'success'   => true,
                'username'  => $username,
                'deleted'   => false,
                'not_found' => true,
            ];
        }

        Log::info('MikroTik: PPPoE encontrado', ['router_id' => $router->id, 'username' => $username, 'secret_id' => $secret['.id'] ?? null]);

        $activeRemoved = $this->removeActiveConnection($router, $username);
        $this->sendCommand($router, '/ppp/secret/remove', ['.id' => $secret['.id']]);

        Log::info('MikroTik: PPPoE eliminado', [
            'router_id'      => $router->id,
            'username'       => $username,
            'active_removed' => $activeRemoved,
        ]);

        return [
            'success'        => true,
            'username'       => $username,
            'deleted'        => true,
            'not_found'      => false,
            'active_removed' => $activeRemoved,
        ];
    }

    public function updatePppoeSecret(
        MikrotikRouter $router,
        string $username,
        string $password,
        string $profile,
        ?string $remoteAddress = null,
        ?string $comment = null,
    ): array {
        if ($this->isMock($router)) {
            Log::info('MikroTik mock: PPPoE secret updated', ['router_id' => $router->id, 'username' => $username]);

            return ['success' => true, 'username' => $username, 'mock' => true];
        }

        $secret = $this->findSecret($router, $username);
        if (! $secret) {
            throw new RuntimeException("Usuario PPPoE '{$username}' no encontrado en MikroTik.");
        }

        $params = [
            '.id'      => $secret['.id'],
            'password' => $password,
            'profile'  => $profile,
            'disabled' => 'false',
        ];

        if ($remoteAddress) {
            $params['remote-address'] = $remoteAddress;
        }

        $comment = $this->normalizeComment($comment);
        if ($comment !== null) {
            $params['comment'] = $comment;
        }

        $this->sendCommand($router, '/ppp/secret/set', $params);
        $this->removeActiveConnection($router, $username);

        return ['success' => true, 'username' => $username];
    }

    private function normalizeComment(?string $comment): ?string
    {
        $value = trim((string) $comment);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, 64);
    }

    public function suspendByAddressList(MikrotikRouter $router, string $ip, ?string $comment = null): array
    {
        $list = $this->corteAddressListName();

        if ($this->isMock($router)) {
            Log::info('MikroTik mock: address-list add', ['router_id' => $router->id, 'list' => $list, 'ip' => $ip]);

            return ['success' => true, 'list' => $list, 'address' => $ip, 'mock' => true];
        }

        if ($this->addressListEntryExists($router, $list, $ip)) {
            return ['success' => true, 'list' => $list, 'address' => $ip, 'already' => true];
        }

        $params = [
            'list'    => $list,
            'address' => $ip,
        ];
        if ($comment) {
            $params['comment'] = $comment;
        }

        $this->sendCommand($router, '/ip/firewall/address-list/add', $params);
        $this->removeActiveConnection($router, null, $ip);

        return ['success' => true, 'list' => $list, 'address' => $ip];
    }

    public function reactivateFromAddressList(MikrotikRouter $router, string $ip): array
    {
        $list = $this->corteAddressListName();

        if ($this->isMock($router)) {
            Log::info('MikroTik mock: address-list remove', ['router_id' => $router->id, 'list' => $list, 'ip' => $ip]);

            return ['success' => true, 'list' => $list, 'address' => $ip, 'mock' => true];
        }

        $entry = $this->findAddressListEntry($router, $list, $ip);
        if (! $entry) {
            return ['success' => true, 'list' => $list, 'address' => $ip, 'skipped' => true];
        }

        $this->sendCommand($router, '/ip/firewall/address-list/remove', ['.id' => $entry['.id']]);

        return ['success' => true, 'list' => $list, 'address' => $ip];
    }

    public function testConnection(MikrotikRouter $router): array
    {
        if ($this->isMock($router)) {
            return ['success' => true, 'mock' => true, 'message' => 'Conexión simulada (router sin host).'];
        }

        try {
            $client = new Client([
                'host' => $router->host,
                'user' => $router->username,
                'pass' => $router->decrypted_password,
                'port' => (int) $router->port,
                'ssl'  => (bool) $router->use_tls,
            ]);

            $client->query(new Query('/system/resource/print'))->read();

            return ['success' => true, 'message' => 'Conexión exitosa al router.'];
        } catch (\Throwable $e) {
            throw new RuntimeException('No se pudo conectar al router: ' . $e->getMessage());
        }
    }

    public function getConnectionStatus(MikrotikRouter $router, string $username): array
    {
        if ($this->isMock($router)) {
            return ['username' => $username, 'online' => false, 'mock' => true];
        }

        $active = $this->findActiveConnection($router, $username);

        return [
            'username' => $username,
            'online'   => ! empty($active),
            'address'  => $active['address'] ?? null,
            'uptime'   => $active['uptime'] ?? null,
        ];
    }

    /**
     * Lista todas las sesiones PPP activas del router (una sola consulta /ppp/active/print).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listActivePppConnections(MikrotikRouter $router): array
    {
        if ($this->isMock($router)) {
            return [];
        }

        return $this->sendCommand($router, '/ppp/active/print', []);
    }

    private function isMock(MikrotikRouter $router): bool
    {
        return empty(trim((string) $router->host));
    }

    private function findSecret(MikrotikRouter $router, string $username): ?array
    {
        $filtered = $this->sendCommand($router, '/ppp/secret/print', [], ['name' => $username]);
        if (! empty($filtered[0])) {
            return $filtered[0];
        }

        foreach ($this->sendCommand($router, '/ppp/secret/print') as $row) {
            if (strcasecmp((string) ($row['name'] ?? ''), $username) === 0) {
                return $row;
            }
        }

        return null;
    }

    private function findActiveConnection(MikrotikRouter $router, ?string $username = null, ?string $address = null): ?array
    {
        $wheres = [];
        if ($username) {
            $wheres['name'] = $username;
        }
        if ($address) {
            $wheres['address'] = $address;
        }

        if ($wheres !== []) {
            $result = $this->sendCommand($router, '/ppp/active/print', [], $wheres);
            if (! empty($result[0])) {
                return $result[0];
            }
        }

        foreach ($this->sendCommand($router, '/ppp/active/print') as $row) {
            if ($username && strcasecmp((string) ($row['name'] ?? ''), $username) === 0) {
                return $row;
            }
            if ($address && ($row['address'] ?? '') === $address) {
                return $row;
            }
        }

        return null;
    }

    private function removeActiveConnection(MikrotikRouter $router, ?string $username = null, ?string $address = null): bool
    {
        $removed = false;

        while (true) {
            $active = $this->findActiveConnection($router, $username, $address);
            if (! $active || ! isset($active['.id'])) {
                break;
            }

            $this->sendCommand($router, '/ppp/active/remove', ['.id' => $active['.id']]);
            $removed = true;
            Log::info('MikroTik: sesión PPP activa eliminada', [
                'router_id' => $router->id,
                'username'  => $username,
                'address'   => $address,
            ]);
        }

        return $removed;
    }

    private function addressListEntryExists(MikrotikRouter $router, string $list, string $address): bool
    {
        return $this->findAddressListEntry($router, $list, $address) !== null;
    }

    private function findAddressListEntry(MikrotikRouter $router, string $list, string $address): ?array
    {
        $result = $this->sendCommand($router, '/ip/firewall/address-list/print', [
            '?list'    => $list,
            '?address' => $address,
        ]);

        return $result[0] ?? null;
    }

    /**
     * @param  array<string, string>  $params  equal() pairs (.id, etc.)
     * @param  array<string, string>  $wheres  where() filters (name, address, …)
     */
    private function sendCommand(MikrotikRouter $router, string $command, array $params = [], array $wheres = []): array
    {
        try {
            $client = new Client([
                'host' => $router->host,
                'user' => $router->username,
                'pass' => $router->decrypted_password,
                'port' => (int) $router->port,
                'ssl'  => (bool) $router->use_tls,
            ]);

            $query = new Query($command);
            foreach ($wheres as $field => $value) {
                $query->where($field, $value);
            }
            foreach ($params as $key => $value) {
                $query->equal($key, $value);
            }

            $responses = $client->query($query)->read();

            return is_array($responses) ? $responses : [];
        } catch (\Throwable $e) {
            Log::error('MikroTik router PPPoE command failed', [
                'router_id' => $router->id,
                'command'   => $command,
                'error'     => $e->getMessage(),
            ]);

            throw new RuntimeException('Error MikroTik: ' . $e->getMessage());
        }
    }
}
