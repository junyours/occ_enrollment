# Writes this computer's current IP address into the .env of the SIS and of the
# mobile app, so that a phone on the same Wi-Fi can reach them. For development
# only. Run it after changing networks: npm run ip

$ErrorActionPreference = 'Stop'

$sis = Split-Path $PSScriptRoot -Parent
$files = @(
    (Join-Path $sis '.env'),
    (Join-Path (Split-Path $sis -Parent) 'sis-mobile-app\.env')
)

# The address on the network that leads to the internet, not one of VirtualBox or Bluetooth.
$route = Get-NetRoute -DestinationPrefix '0.0.0.0/0' -ErrorAction SilentlyContinue |
    Sort-Object { $_.RouteMetric + $_.InterfaceMetric } |
    Select-Object -First 1

if (-not $route) {
    Write-Host 'This computer is not connected to a network. Nothing was changed.'
    exit 1
}

$ip = Get-NetIPAddress -InterfaceIndex $route.InterfaceIndex -AddressFamily IPv4 |
    Select-Object -First 1 -ExpandProperty IPAddress

$changed = $false

foreach ($file in $files) {
    if (-not (Test-Path -LiteralPath $file)) {
        Write-Host "Not found, skipped: $file"
        continue
    }

    $before = [IO.File]::ReadAllText($file)

    if ($before -match '(?m)^APP_ENV=["'']?production') {
        Write-Host "This is a live site, skipped: $file"
        continue
    }

    # Only the address itself: the port and the rest of each line stay.
    $after = $before -replace '(?m)^((?:APP_URL|EXPO_PUBLIC_API_URL)=["'']?https?://)[^:/"''\s]+', "`${1}$ip"
    $after = $after -replace '(?m)^(SERVER_HOST=)[^\r\n]*', "`${1}$ip"

    if ($after -ceq $before) {
        Write-Host "Already right: $file"
        continue
    }

    # Not Set-Content, which would change the encoding of the file.
    [IO.File]::WriteAllText($file, $after)
    Write-Host "Updated: $file"
    $changed = $true
}

Write-Host "Your IP address is $ip"

if ($changed) {
    Write-Host 'Now restart both: "php artisan serve" for the SIS and "npx expo start -c" for the app.'
}
