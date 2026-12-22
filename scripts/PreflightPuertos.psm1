Set-StrictMode -Version Latest

function Assert-CamdixPortsAvailable {
    [CmdletBinding()]
    param (
        [Parameter(Mandatory = $true)]
        [ValidateNotNullOrEmpty()]
        [int[]] $Ports,

        [Parameter()]
        [ValidateNotNullOrEmpty()]
        [string] $Address = '127.0.0.1'
    )

    $ipAddress = [System.Net.IPAddress]::Parse($Address)

    foreach ($port in $Ports) {
        if ($port -lt 1 -or $port -gt 65535) {
            throw "Puerto local inválido: $port."
        }

        $listener = [System.Net.Sockets.TcpListener]::new($ipAddress, $port)

        try {
            $listener.Start()
        } catch {
            throw "El puerto local $Address`:$port ya está ocupado o no se puede enlazar. Cierra el servicio que lo utiliza y vuelve a iniciar CAMDIX ERP."
        } finally {
            $listener.Stop()
        }
    }
}

Export-ModuleMember -Function Assert-CamdixPortsAvailable
