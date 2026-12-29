<?php

namespace AddonModule\RealtimeRegisterSsl\models\panelTls;

use Exception;
use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Stores per WHMCS server whether the TLS certificate of its hosting panel has to be valid.
 * A server without a row is verified.
 */
class Repository
{
    public const PANEL_TYPES = ['cpanel', 'directadmin', 'directadmin-extended', 'plesk'];

    public string $tableName = 'REALTIMEREGISTERSSL_panel_tls';

    /**
     * @param bool $keepExistingUnverified Opt out the current servers, so installations from before this setting keep
     * working until an admin enables verification. Only has effect when the table does not exist yet.
     * @throws Exception
     */
    public function createTable(bool $keepExistingUnverified): void
    {
        if (Capsule::schema()->hasTable($this->tableName)) {
            return;
        }

        Capsule::schema()->create($this->tableName, function ($table) {
            $table->engine = 'InnoDB';
            $table->integer('server_id')->primary();
            $table->boolean('verify_tls');
        });

        if (!$keepExistingUnverified) {
            return;
        }

        try {
            foreach ($this->getServers() as $server) {
                $this->setVerify((int)$server->id, false);
            }
        } catch (Exception $e) {
            // Without the opt-outs the existing servers would be verified, so let the next attempt start over
            $this->dropTable();
            throw $e;
        }
    }

    public function dropTable(): void
    {
        Capsule::schema()->dropIfExists($this->tableName);
    }

    public function shouldVerify(int $serverId): bool
    {
        // The new files are in place, but WHMCS did not run the module upgrade yet: keep the old behaviour until then
        if (!Capsule::schema()->hasTable($this->tableName)) {
            return false;
        }

        $verify = Capsule::table($this->tableName)->where('server_id', $serverId)->value('verify_tls');

        return $verify === null || (bool)$verify;
    }

    public function setVerify(int $serverId, bool $verify): void
    {
        Capsule::table($this->tableName)->updateOrInsert(
            ['server_id' => $serverId],
            ['verify_tls' => $verify ? 1 : 0]
        );
    }

    /**
     * @return iterable<object> The WHMCS servers with a supported hosting panel
     */
    public function getServers(): iterable
    {
        return Capsule::table('tblservers')
            ->whereIn('type', self::PANEL_TYPES)
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'hostname', 'ipaddress', 'port']);
    }

    public function getServer(int $serverId): ?object
    {
        return $this->getServers()->firstWhere('id', $serverId);
    }

    public function hasUnverifiedServers(): bool
    {
        foreach ($this->getServers() as $server) {
            if (!$this->shouldVerify((int)$server->id)) {
                return true;
            }
        }

        return false;
    }
}
