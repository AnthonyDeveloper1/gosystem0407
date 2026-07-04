<?php

use App\Http\Controllers\ActiveClientController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\ClientActionLogController;
use App\Http\Controllers\ClientContractController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientEvidenceController;
use App\Http\Controllers\CrmWhatsappSettingsController;
use App\Http\Controllers\MessageTemplateController;
use App\Http\Controllers\CutSettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InstallationController;
use App\Http\Controllers\InstallationSmartoltController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\IpPoolAddressController;
use App\Http\Controllers\IpPoolController;
use App\Http\Controllers\PonNetworkMappingController;
use App\Http\Controllers\PppoePlanController;
use App\Http\Controllers\SalesGoalSettingsController;
use App\Http\Controllers\SalesLeadController;
use App\Http\Controllers\SalesProspectController;
use App\Http\Controllers\SalesRiskClientController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SmartoltController;
use App\Http\Controllers\SmartoltSettingController;
use App\Http\Controllers\TechnicianPortalController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ZoneController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — GO Systems & Technology (base)
|--------------------------------------------------------------------------
*/

Route::post('/login', [AuthController::class, 'login']);
Route::get('/branding', [BrandingController::class, 'show']);
Route::get('/manifest.webmanifest', [BrandingController::class, 'manifest']);

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
    Route::put('/me/dni', [AuthController::class, 'updateDni']);
    Route::put('/me/password', [AuthController::class, 'updatePassword']);
    Route::post('/me/avatar', [AuthController::class, 'uploadAvatar']);
    Route::delete('/me/avatar', [AuthController::class, 'deleteAvatar']);

    Route::get('/app-config', [SettingsController::class, 'publicConfig']);

    Route::middleware('role:vendedora,admin,supervisor,atencion_cliente')->group(function () {
        Route::get('evidence/capabilities', [ClientEvidenceController::class, 'capabilities']);
        Route::get('clients/lookup-by-documento', [ClientController::class, 'lookupByDocumento']);
        Route::get('/reniec/{dni}', [SettingsController::class, 'reniec'])
            ->middleware('throttle:20,1');
    });

    Route::middleware('role:vendedora,admin,supervisor,atencion_cliente')->prefix('ventas')->group(function () {
        Route::get('catalog', [SalesProspectController::class, 'catalog']);
        Route::get('prospectos/resumen', [SalesProspectController::class, 'summary']);
        Route::get('prospectos', [SalesProspectController::class, 'index']);
        Route::get('prospectos/{prospect}', [SalesProspectController::class, 'show']);
        Route::get('metas/avance', [SalesGoalSettingsController::class, 'progress']);
    });

    Route::middleware('role:vendedora,admin,supervisor')->prefix('ventas')->group(function () {
        Route::post('prospectos', [SalesProspectController::class, 'store']);
        Route::post('prospectos/{prospect}/evidence', [SalesProspectController::class, 'storeEvidence']);

        Route::get('leads', [SalesLeadController::class, 'index']);
        Route::post('leads', [SalesLeadController::class, 'store']);
        Route::get('leads/{salesLead}', [SalesLeadController::class, 'show']);
        Route::put('leads/{salesLead}', [SalesLeadController::class, 'update']);
        Route::patch('leads/{salesLead}/estado', [SalesLeadController::class, 'updateEstado']);
        Route::get('leads/{salesLead}/convertir', [SalesLeadController::class, 'convertPrefill']);
    });

    Route::middleware('role:admin,supervisor')->prefix('ventas')->group(function () {
        Route::post('prospectos/eliminar-seleccionados', [SalesProspectController::class, 'destroyBulk']);
        Route::delete('prospectos/{prospect}', [SalesProspectController::class, 'destroy']);
    });

    Route::middleware('role:admin')->prefix('ventas')->group(function () {
        Route::delete('leads/{salesLead}', [SalesLeadController::class, 'destroy']);
    });

    Route::middleware('role:vendedora')->group(function () {
        Route::get('sales/risk-clients', [SalesRiskClientController::class, 'index']);
    });

    Route::middleware('role:admin,supervisor,atencion_cliente')->prefix('ventas')->group(function () {
        Route::get('prospectos/{prospect}/alta', [SalesProspectController::class, 'showForAlta']);
        Route::post('prospectos/{prospect}/iniciar-registro', [SalesProspectController::class, 'startRegistration']);
        Route::post('prospectos/{prospect}/cancelar-registro', [SalesProspectController::class, 'cancelRegistration']);
        Route::post('prospectos/{prospect}/validar', [SalesProspectController::class, 'validateProspect']);
    });

    Route::middleware('role:tecnico')->prefix('tecnico')->group(function () {
        Route::get('resumen', [TechnicianPortalController::class, 'summary']);
        Route::get('perfil', [TechnicianPortalController::class, 'profile']);
        Route::get('evidence/capabilities', [ClientEvidenceController::class, 'capabilities']);
        Route::get('altas-disponibles', [TechnicianPortalController::class, 'availableAltas']);
        Route::get('mis-solicitudes-altas', [TechnicianPortalController::class, 'myAltaClaims']);
        Route::post('instalaciones/{installation}/solicitar-alta', [TechnicianPortalController::class, 'solicitarAlta']);
        Route::get('tickets/resumen', [TechnicianPortalController::class, 'ticketsSummary']);
        Route::get('tickets/disponibles', [TechnicianPortalController::class, 'ticketsDisponibles']);
        Route::get('tickets/activos', [TechnicianPortalController::class, 'ticketsActivos']);
        Route::get('tickets/historial', [TechnicianPortalController::class, 'ticketsHistorial']);
        Route::get('tickets/{ticket}', [TechnicianPortalController::class, 'ticketShow']);
        Route::post('tickets/{ticket}/aceptar', [TechnicianPortalController::class, 'ticketAceptar']);
        Route::post('tickets/{ticket}/en-camino', [TechnicianPortalController::class, 'ticketEnCamino']);
        Route::post('tickets/{ticket}/en-sitio', [TechnicianPortalController::class, 'ticketEnSitio']);
        Route::post('tickets/{ticket}/finalizar', [TechnicianPortalController::class, 'ticketFinalizar']);
        Route::get('instalaciones', [TechnicianPortalController::class, 'listInstalaciones']);
        Route::get('instalaciones/{client}/fase', [TechnicianPortalController::class, 'faseMovil']);
        Route::get('instalaciones/{client}/evidencias', [TechnicianPortalController::class, 'evidenciasStatus']);
        Route::post('instalaciones/{client}/evidencias', [TechnicianPortalController::class, 'completarEvidencias']);
        Route::get('instalaciones/{client}/onu-preview', [TechnicianPortalController::class, 'onuPreview']);
        Route::post('instalaciones/{client}/preinstalar', [TechnicianPortalController::class, 'preinstalar']);
        Route::post('instalaciones/{client}/verificar-preinstalacion', [TechnicianPortalController::class, 'verificarPreinstalacion']);
        Route::post('instalaciones/{client}/desvincular-onu', [TechnicianPortalController::class, 'desvincularOnu']);
        Route::get('instalaciones/{client}/preinstalacion', [TechnicianPortalController::class, 'estadoPreinstalacion']);
        Route::post('instalaciones/{client}/finalizar', [TechnicianPortalController::class, 'finalizar']);
        Route::post('instalaciones/{client}/instalar', [TechnicianPortalController::class, 'instalar']);
    });

    Route::middleware('role:admin,supervisor,atencion_cliente,tecnico')->group(function () {
        Route::get('clients', [ClientController::class, 'index']);
        Route::get('clients/catalog', [ClientController::class, 'catalog']);
        Route::get('clients/{client}/evidence', [ClientEvidenceController::class, 'index']);
        Route::post('clients/{client}/evidence', [ClientEvidenceController::class, 'store']);

        Route::get('instalaciones/summary', [InstallationController::class, 'summary']);
        Route::middleware('role:admin,supervisor,atencion_cliente')->group(function () {
            Route::get('instalaciones/solicitudes-tecnicos', [InstallationController::class, 'technicianRequestsPending']);
            Route::post('instalaciones/solicitudes-tecnicos/{installationTechnicianRequest}/aprobar', [InstallationController::class, 'approveTechnicianRequest']);
            Route::post('instalaciones/solicitudes-tecnicos/{installationTechnicianRequest}/rechazar', [InstallationController::class, 'rejectTechnicianRequest']);
        });
        Route::get('instalaciones/{client}', [InstallationController::class, 'show']);
        Route::post('instalaciones/{client}/programar', [InstallationController::class, 'programar'])
            ->middleware('role:admin,supervisor,atencion_cliente');
        Route::post('instalaciones/{client}/reprogramar', [InstallationController::class, 'reprogramar'])
            ->middleware('role:admin,supervisor,atencion_cliente');
        Route::post('instalaciones/{client}/rechazar', [InstallationController::class, 'rechazar'])
            ->middleware('role:admin,supervisor,atencion_cliente');
        Route::post('instalaciones/{client}/cancelar', [InstallationController::class, 'cancelarInstalacion'])
            ->middleware('role:admin,supervisor,atencion_cliente');
        Route::post('instalaciones/{client}/iniciar', [InstallationController::class, 'iniciar']);
        Route::put('instalaciones/{client}/paso-1', [InstallationController::class, 'paso1']);
        Route::put('instalaciones/{client}/paso-2', [InstallationController::class, 'paso2']);
        Route::put('instalaciones/{client}/paso-3', [InstallationController::class, 'paso3']);
        Route::put('instalaciones/{client}/paso-4', [InstallationController::class, 'paso4']);
        Route::post('instalaciones/{client}/en-camino', [InstallationController::class, 'enCamino']);
        Route::post('instalaciones/{client}/observar', [InstallationController::class, 'observar']);
        Route::post('instalaciones/{client}/finalizar-campo', [InstallationController::class, 'finalizarCampo']);

        Route::prefix('instalaciones/{installation}/smartolt')->group(function () {
            Route::get('pending-onus', [InstallationSmartoltController::class, 'pendingOnus']);
            Route::post('link-onu', [InstallationSmartoltController::class, 'linkOnu']);
            Route::post('authorize-onu', [InstallationSmartoltController::class, 'authorizeOnu']);
            Route::post('retry-network-assignment', [InstallationSmartoltController::class, 'retryNetworkAssignment']);
            Route::post('provision-pppoe', [InstallationSmartoltController::class, 'provisionPppoe']);
            Route::post('register-mikrotik-pppoe', [InstallationSmartoltController::class, 'registerMikrotikPppoe']);
        });
    });

    Route::middleware('role:admin,supervisor,atencion_cliente')->group(function () {
        Route::get('/dashboard', DashboardController::class);
        Route::get('/dashboard/resumen', DashboardController::class);
        Route::get('clientes/por-documento/{documento}/servicios', [ClientController::class, 'serviciosPorDocumento']);
        Route::get('clients/ip-pools/{ip_pool}/addresses-disponibles', [ClientController::class, 'poolAddressesDisponibles']);
        Route::get('clients/ip-pools/{ip_pool}/siguiente-ip', [ClientController::class, 'siguienteIp']);
        Route::post('clients/pre-alta', [ClientController::class, 'storePreAlta']);

        Route::delete('clients/{client}/evidence/{evidence}', [ClientEvidenceController::class, 'destroy']);
        Route::delete('clients/{client}/contracts/{contract}', [ClientContractController::class, 'destroy'])
            ->middleware('role:admin,supervisor');

        Route::delete('instalaciones/{installation}/delete-with-client', [InstallationController::class, 'deleteWithClient'])
            ->middleware('role:admin,supervisor');
        Route::delete('instalaciones/clientes/{client}/delete-with-client', [InstallationController::class, 'deleteWithClientByClient'])
            ->middleware('role:admin,supervisor');
        Route::post('instalaciones/delete-all-with-clients', [InstallationController::class, 'deleteAllWithClients'])
            ->middleware('role:admin,supervisor');
        Route::post('instalaciones/{client}/completar', [InstallationController::class, 'completar']);
        Route::delete('instalaciones/{client}', [InstallationController::class, 'destroy']);

        Route::get('client-evidence', [ClientEvidenceController::class, 'indexGlobal']);
        Route::get('client-contracts', [ClientContractController::class, 'indexGlobal']);

        Route::get('clientes-activos/mapa', [ActiveClientController::class, 'mapa']);
        Route::get('clientes-activos/conexiones', [ActiveClientController::class, 'conexiones']);
        Route::get('clientes-activos', [ActiveClientController::class, 'index']);
        Route::get('clientes-activos/{client}', [ActiveClientController::class, 'show']);
        Route::get('clientes-activos/{client}/estadisticas', [ActiveClientController::class, 'estadisticas']);
        Route::get('clientes-activos/{client}/smartolt', [ActiveClientController::class, 'smartolt']);
        Route::post('clientes-activos/{client}/smartolt/wifi', [ActiveClientController::class, 'aplicarWifi']);
        Route::post('clientes-activos/{client}/smartolt/resync', [ActiveClientController::class, 'resyncSmartolt']);
        Route::get('clientes-activos/{client}/activity-log', [ClientActionLogController::class, 'index']);
        Route::get('clientes-activos/{client}/ip-pools/{ip_pool}/addresses', [ActiveClientController::class, 'poolAddresses']);
        Route::put('clientes-activos/{client}/servicio', [ActiveClientController::class, 'updateServicio']);
        Route::put('clientes-activos/{client}/coordenadas', [ActiveClientController::class, 'updateCoordenadas']);
        Route::put('clientes-activos/{client}/notificaciones', [ActiveClientController::class, 'updateNotificaciones']);
        Route::post('clientes-activos/{client}/liberar-ip', [ActiveClientController::class, 'liberarIp']);
        Route::post('clientes-activos/{client}/cancelar', [ActiveClientController::class, 'cancelar']);

        Route::get('clients/{client}/contracts', [ClientContractController::class, 'index']);
        Route::post('clients/{client}/contracts', [ClientContractController::class, 'store']);
        Route::put('clients/{client}/contracts/{contract}', [ClientContractController::class, 'update']);

        Route::get('facturas', [InvoiceController::class, 'index']);
        Route::get('facturas/{invoice}', [InvoiceController::class, 'show']);
        Route::post('facturas/{invoice}/pagar', [InvoiceController::class, 'pagar']);

        Route::get('facturacion/configuracion', [BillingController::class, 'getConfig']);
        Route::get('facturacion/ciclos', [BillingController::class, 'cycles']);

        Route::get('tickets/catalog', [TicketController::class, 'catalog']);
        Route::get('tickets/summary', [TicketController::class, 'summary']);
        Route::get('tickets/abiertos-por-dia', [TicketController::class, 'openByDay']);
        Route::get('tickets/buscar-clientes', [TicketController::class, 'searchClients']);
        Route::get('tickets', [TicketController::class, 'index']);
        Route::post('tickets', [TicketController::class, 'store']);
        Route::get('tickets/{ticket}', [TicketController::class, 'show']);
        Route::patch('tickets/{ticket}', [TicketController::class, 'update']);
        Route::post('tickets/{ticket}/seguimiento', [TicketController::class, 'changeSeguimiento']);
        Route::post('tickets/{ticket}/estado', [TicketController::class, 'changeEstado']);
        Route::post('tickets/{ticket}/comentario', [TicketController::class, 'comentario']);
        Route::post('tickets/{ticket}/cerrar', [TicketController::class, 'cerrar']);
        Route::post('tickets/{ticket}/reabrir', [TicketController::class, 'reabrir']);
        Route::post('tickets/{ticket}/asignar-tecnico', [TicketController::class, 'assignTechnician']);
        Route::get('tickets/tecnicos', [TicketController::class, 'tecnicos']);
        Route::get('clients/{client}/tickets', [TicketController::class, 'forClient']);
    });

    Route::middleware('role:vendedora,admin,supervisor,atencion_cliente')->group(function () {
        Route::get('zones/select', [ZoneController::class, 'select']);
    });

    Route::middleware('role:admin,supervisor,atencion_cliente')->group(function () {
        Route::get('zones', [ZoneController::class, 'index']);
        Route::get('zones/{zone}', [ZoneController::class, 'show']);
    });

    Route::middleware('role:admin,supervisor')->group(function () {
        Route::post('zones', [ZoneController::class, 'store']);
        Route::put('zones/{zone}', [ZoneController::class, 'update']);
        Route::delete('zones/{zone}', [ZoneController::class, 'destroy']);
        Route::patch('zones/{zone}/toggle-status', [ZoneController::class, 'toggleStatus']);
    });

    Route::middleware('role:admin,supervisor')->group(function () {
        Route::post('clientes-activos/{client}/suspender', [ActiveClientController::class, 'suspender']);
        Route::post('clientes-activos/{client}/reactivar', [ActiveClientController::class, 'reactivar']);
        Route::delete('clientes-activos/{client}/eliminar-sistema-mikrotik', [ActiveClientController::class, 'eliminarSistemaMikrotik']);
        Route::post('clientes-activos/{client}/test-mikrotik', [ActiveClientController::class, 'testMikrotik']);
        Route::post('clientes-activos/{client}/actualizar-pppoe', [ActiveClientController::class, 'actualizarPppoe']);

        Route::post('facturacion/simular-ciclo', [BillingController::class, 'simulateCycle']);
    });

    Route::middleware('role:admin,supervisor')->prefix('settings')->group(function () {
        Route::get('smartolt', [SmartoltSettingController::class, 'show']);
        Route::post('smartolt', [SmartoltSettingController::class, 'update']);
        Route::post('smartolt/test-connection', [SmartoltSettingController::class, 'testConnection']);
    });

    Route::middleware('role:admin,supervisor,tecnico,atencion_cliente')->prefix('smartolt')->group(function () {
        Route::get('pending-onus', [SmartoltController::class, 'pendingOnus']);
        Route::get('authorization-presets', [SmartoltController::class, 'authorizationPresets']);
    });

    Route::middleware('role:admin,supervisor')->prefix('smartolt')->group(function () {
        Route::get('dashboard', [SmartoltController::class, 'dashboard']);
        Route::get('summary', [SmartoltController::class, 'summary']);
        Route::get('configured-onus', [SmartoltController::class, 'configuredOnus']);
        Route::get('configured-onus/{externalId}/detail', [SmartoltController::class, 'configuredOnuDetail']);
        Route::post('configured-onus/{externalId}/tr069-admin', [SmartoltController::class, 'configuredOnuTr069Admin']);
        Route::get('configured-onus/{externalId}/tr069-config', [SmartoltController::class, 'configuredOnuTr069Config']);
        Route::post('configured-onus/{externalId}/wifi', [SmartoltController::class, 'configuredOnuWifi']);
        Route::post('configured-onus/{externalId}/pppoe', [SmartoltController::class, 'configuredOnuPppoe']);
        Route::get('configured-onus/{externalId}/graphs', [SmartoltController::class, 'configuredOnuGraph']);
        Route::post('configured-onus/{externalId}/reboot', [SmartoltController::class, 'configuredOnuReboot']);
        Route::post('configured-onus/{externalId}/resync', [SmartoltController::class, 'configuredOnuResync']);
        Route::post('configured-onus/{externalId}/disable', [SmartoltController::class, 'configuredOnuDisable']);
        Route::post('configured-onus/{externalId}/enable', [SmartoltController::class, 'configuredOnuEnable']);
        Route::delete('configured-onus/{externalId}', [SmartoltController::class, 'configuredOnuDelete']);
        Route::get('unauthorized-onus', [SmartoltController::class, 'unauthorizedOnus']);
        Route::post('pending-onus/{sn}/authorize', [SmartoltController::class, 'authorizePendingOnu']);
    });

    Route::middleware('role:admin,supervisor')->group(function () {
        Route::get('ajustes/metas-ventas', [SalesGoalSettingsController::class, 'show']);
        Route::put('ajustes/metas-ventas', [SalesGoalSettingsController::class, 'update'])->middleware('role:admin');

        Route::get('ajustes/crm-whatsapp/status', [CrmWhatsappSettingsController::class, 'status']);

        Route::get('ajustes/message-templates', [MessageTemplateController::class, 'index']);
        Route::get('ajustes/message-templates/{messageTemplate}', [MessageTemplateController::class, 'show']);

        Route::put('facturacion/configuracion', [BillingController::class, 'updateConfig'])->middleware('role:admin');
        Route::post('facturacion/configuracion/restaurar', [BillingController::class, 'restoreConfig'])->middleware('role:admin');
        Route::post('facturacion/ciclos', [BillingController::class, 'storeBillingCycle'])->middleware('role:admin');
        Route::put('facturacion/ciclos/{billingCycle}', [BillingController::class, 'updateBillingCycle'])->middleware('role:admin');
        Route::delete('facturacion/ciclos/{billingCycle}', [BillingController::class, 'destroyBillingCycle'])->middleware('role:admin');
        Route::post('facturacion/generar-periodo', [BillingController::class, 'generatePeriod'])->middleware('role:admin');
        Route::post('facturacion/procesar-ahora', [BillingController::class, 'processNow'])->middleware('role:admin');
        Route::post('facturas/{invoice}/anular', [InvoiceController::class, 'anular'])->middleware('role:admin');
    });

    Route::middleware('role:admin,supervisor')->group(function () {
        Route::apiResource('pon-network-mappings', PonNetworkMappingController::class)->except(['create', 'edit']);
    });

    Route::middleware('role:admin')->group(function () {
        Route::apiResource('ip-pools', IpPoolController::class);
        Route::get('ip-pools/{ip_pool}/addresses', [IpPoolController::class, 'addresses']);
        Route::get('ip-pools/{ip_pool}/addresses/disponibles', [IpPoolController::class, 'addressesDisponibles']);
        Route::get('ip-pools/{ip_pool}/siguiente-ip', [IpPoolController::class, 'siguienteIp']);

        Route::patch('ip-pool-addresses/{ip_pool_address}/reservar', [IpPoolAddressController::class, 'reservar']);
        Route::patch('ip-pool-addresses/{ip_pool_address}/liberar', [IpPoolAddressController::class, 'liberar']);
        Route::patch('ip-pool-addresses/{ip_pool_address}/ocupar', [IpPoolAddressController::class, 'ocupar']);
        Route::patch('ip-pool-addresses/{ip_pool_address}', [IpPoolAddressController::class, 'update']);

        Route::apiResource('pppoe-plans', PppoePlanController::class);
    });

    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('settings', [SettingsController::class, 'index']);
        Route::post('settings', [SettingsController::class, 'update']);
        Route::post('settings/test-reniec', [SettingsController::class, 'testReniec']);
        Route::delete('settings/reniec-token', [SettingsController::class, 'clearToken']);

        Route::get('crm-whatsapp', [CrmWhatsappSettingsController::class, 'show']);
        Route::put('crm-whatsapp', [CrmWhatsappSettingsController::class, 'update']);
        Route::post('crm-whatsapp/test', [CrmWhatsappSettingsController::class, 'test']);

        Route::post('message-templates', [MessageTemplateController::class, 'store']);
        Route::put('message-templates/{messageTemplate}', [MessageTemplateController::class, 'update']);
        Route::patch('message-templates/{messageTemplate}/active', [MessageTemplateController::class, 'toggleActive']);
        Route::post('message-templates/{messageTemplate}/preview', [MessageTemplateController::class, 'preview']);
        Route::post('message-templates/{messageTemplate}/test-send', [MessageTemplateController::class, 'sendTest']);

        Route::get('routers', [SettingsController::class, 'routers']);
        Route::post('routers', [SettingsController::class, 'storeRouter']);
        Route::put('routers/{router}', [SettingsController::class, 'updateRouter']);
        Route::delete('routers/{router}', [SettingsController::class, 'destroyRouter']);
        Route::post('routers/{router}/test', [SettingsController::class, 'testRouter']);
        Route::get('routers/{router}/ppp-profiles', [PppoePlanController::class, 'pppProfiles']);

        Route::get('corte/configuracion', [CutSettingsController::class, 'show']);
        Route::put('corte/configuracion', [CutSettingsController::class, 'update']);
        Route::post('corte/generar-script', [CutSettingsController::class, 'generateScript']);
        Route::post('corte/comando-prueba', [CutSettingsController::class, 'testCommands']);

        Route::apiResource('users', UserController::class);

        Route::prefix('backup')->group(function () {
            Route::get('config', [BackupController::class, 'getConfig']);
            Route::post('config', [BackupController::class, 'saveConfig']);
            Route::post('run', [BackupController::class, 'runBackup']);
            Route::get('logs', [BackupController::class, 'getLogs']);
        });

        Route::post('branding/sidebar-cover', [BrandingController::class, 'updateSidebarCover']);
        Route::delete('branding/sidebar-cover', [BrandingController::class, 'removeSidebarCover']);
        Route::put('branding/login', [BrandingController::class, 'updateLoginBranding']);
        Route::post('branding/login-logo', [BrandingController::class, 'updateLoginLogo']);
        Route::delete('branding/login-logo', [BrandingController::class, 'removeLoginLogo']);
        Route::post('branding/login-brand-logo', [BrandingController::class, 'updateLoginBrandLogo']);
        Route::delete('branding/login-brand-logo', [BrandingController::class, 'removeLoginBrandLogo']);
        Route::post('branding/erp-logo', [BrandingController::class, 'updateErpLogo']);
        Route::delete('branding/erp-logo', [BrandingController::class, 'removeErpLogo']);
        Route::post('branding/portal-logo', [BrandingController::class, 'updatePortalLogo']);
        Route::delete('branding/portal-logo', [BrandingController::class, 'removePortalLogo']);
        Route::post('branding/pwa-icon', [BrandingController::class, 'updatePwaIcon']);
        Route::delete('branding/pwa-icon', [BrandingController::class, 'removePwaIcon']);
        Route::put('company-profile', [CompanyProfileController::class, 'update']);
    });
});
