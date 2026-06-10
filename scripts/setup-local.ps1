param(
    [Parameter(Mandatory = $true)]
    [string]$PostgresPassword
)

$ErrorActionPreference = "Stop"

$php = "C:\Users\go\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.2_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe"
$psql = "C:\Program Files\PostgreSQL\18\bin\psql.exe"
$backend = Join-Path $PSScriptRoot "..\backend"
$env:PGPASSWORD = $PostgresPassword

Write-Host "==> Verificando conexion a PostgreSQL..."
& $psql -U postgres -h 127.0.0.1 -c "SELECT 1" | Out-Null

Write-Host "==> Creando base de datos gosystems (si no existe)..."
$dbExists = & $psql -U postgres -h 127.0.0.1 -tAc "SELECT 1 FROM pg_database WHERE datname='gosystems'"
if ($dbExists -ne "1") {
    & $psql -U postgres -h 127.0.0.1 -c "CREATE DATABASE gosystems"
}

Write-Host "==> Actualizando backend/.env..."
$envFile = Join-Path $backend ".env"
$content = Get-Content $envFile -Raw
$content = $content -replace "(?m)^DB_PASSWORD=.*", "DB_PASSWORD=$PostgresPassword"
Set-Content $envFile $content -NoNewline

Push-Location $backend
try {
    Write-Host "==> Ejecutando migraciones..."
    & $php artisan migrate --force

    Write-Host "==> Creando usuarios base..."
    & $php artisan db:seed --force

    Write-Host "==> Creando usuario 71988463..."
    & $php artisan tinker --execute="App\Models\User::updateOrCreate(['dni'=>'71988463'],['name'=>'Usuario GO Systems','email'=>'71988463@gosystems.local','password'=>'A71988463a','role'=>'admin','active'=>true]);"
} finally {
    Pop-Location
    Remove-Item Env:PGPASSWORD -ErrorAction SilentlyContinue
}

Write-Host ""
Write-Host "Listo. Inicia el backend con:"
Write-Host "  cd backend"
Write-Host "  php artisan serve"
Write-Host ""
Write-Host "Credenciales:"
Write-Host "  DNI: 71988463"
Write-Host "  Password: A71988463a"
