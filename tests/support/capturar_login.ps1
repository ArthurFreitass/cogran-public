param([Parameter(Mandatory=$true)][string]$Url,[Parameter(Mandatory=$true)][string]$OutputDirectory)
$ErrorActionPreference='Stop'
$out=[IO.Path]::GetFullPath($OutputDirectory)
$temp=[IO.Path]::GetFullPath([IO.Path]::GetTempPath()).TrimEnd('\')
if([IO.Path]::GetDirectoryName($out) -ne $temp -or [IO.Path]::GetFileName($out) -notmatch '^cogran-public-teste-[a-f0-9]{32}$' -or $Url -notmatch '^http://127[.]0[.]0[.]1:[0-9]+/login$'){throw 'Captura fora do ensaio local isolado.'}
$edge='C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
if(-not(Test-Path -LiteralPath $edge -PathType Leaf)){throw 'Edge não encontrado no caminho de teste.'}
$profile=Join-Path $out ('edge-cdp-'+[guid]::NewGuid().ToString('N'))
$browser=$null;$socket=$null;$script:cdpId=0
function Invoke-Cdp([string]$Method,[hashtable]$Params=@{}){
    $script:cdpId++;$id=$script:cdpId
    $json=@{id=$id;method=$Method;params=$Params}|ConvertTo-Json -Depth 20 -Compress
    $bytes=[Text.Encoding]::UTF8.GetBytes($json)
    $segment=[ArraySegment[byte]]::new($bytes)
    $timeout=[Threading.CancellationTokenSource]::new(15000)
    try{
        $null=$socket.SendAsync($segment,[Net.WebSockets.WebSocketMessageType]::Text,$true,$timeout.Token).GetAwaiter().GetResult()
        while($true){
            $buffer=New-Object byte[] 65536;$stream=[IO.MemoryStream]::new()
            try{
                do{
                    $received=$socket.ReceiveAsync([ArraySegment[byte]]::new($buffer),$timeout.Token).GetAwaiter().GetResult()
                    if($received.MessageType -eq [Net.WebSockets.WebSocketMessageType]::Close){throw 'CDP encerrou antes da resposta.'}
                    $stream.Write($buffer,0,$received.Count)
                }while(-not $received.EndOfMessage)
                $reply=[Text.Encoding]::UTF8.GetString($stream.ToArray())|ConvertFrom-Json
            }finally{$stream.Dispose()}
            if($reply.id -eq $id){if($reply.error){throw ('Falha CDP em '+$Method)};return $reply.result}
        }
    }finally{$timeout.Dispose()}
}
try{
    $browser=Start-Process -FilePath $edge -ArgumentList @('--headless=new','--no-sandbox','--disable-gpu','--no-first-run','--no-default-browser-check','--disable-background-networking','--remote-debugging-port=0',('--user-data-dir="'+$profile+'"'),'about:blank') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $out 'edge.out') -RedirectStandardError (Join-Path $out 'edge.err')
    $active=Join-Path $profile 'DevToolsActivePort';$ready=$false
    for($i=0;$i -lt 100;$i++){if(Test-Path -LiteralPath $active){$ready=$true;break};if($browser.HasExited){throw 'Edge encerrou.'};Start-Sleep -Milliseconds 100}
    if(-not $ready){throw 'CDP indisponível.'}
    $port=[int](Get-Content -LiteralPath $active -TotalCount 1)
    $target=Invoke-RestMethod -Uri ("http://127.0.0.1:$port/json/new?about:blank") -Method Put -UseBasicParsing
    $socket=[Net.WebSockets.ClientWebSocket]::new();$socket.Options.Proxy=$null
    $connect=[Threading.CancellationTokenSource]::new(10000)
    try{$null=$socket.ConnectAsync([Uri]$target.webSocketDebuggerUrl,$connect.Token).GetAwaiter().GetResult()}finally{$connect.Dispose()}
    $null=Invoke-Cdp 'Page.enable';$null=Invoke-Cdp 'Runtime.enable'
    $results=@()
    foreach($view in @(@{name='desktop';width=1440;height=900;mobile=$false},@{name='celular';width=390;height=844;mobile=$true})){
        $image=Join-Path $out ('login-'+$view.name+'.png')
        if(Test-Path -LiteralPath $image){throw 'Captura existente não será sobrescrita.'}
        $null=Invoke-Cdp 'Emulation.setDeviceMetricsOverride' @{width=$view.width;height=$view.height;deviceScaleFactor=1;mobile=$view.mobile}
        $null=Invoke-Cdp 'Page.navigate' @{url=$Url}
        $loaded=$false
        for($i=0;$i -lt 100;$i++){
            Start-Sleep -Milliseconds 100
            $state=Invoke-Cdp 'Runtime.evaluate' @{expression="document.readyState==='complete' && !!document.querySelector('#login')";returnByValue=$true}
            if($state.result.value){$loaded=$true;break}
        }
        if(-not $loaded){throw 'Tela de login não carregou.'}
        $null=Invoke-Cdp 'Runtime.evaluate' @{expression="document.fonts.ready.then(()=>new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r))))";awaitPromise=$true;returnByValue=$true}
        $measure=Invoke-Cdp 'Runtime.evaluate' @{expression="({viewport:innerWidth,document:document.documentElement.scrollWidth,image:document.querySelector('.brand-symbol img').naturalWidth})";returnByValue=$true}
        $m=$measure.result.value
        if($m.viewport -ne $view.width -or $m.document -gt $view.width -or $m.image -lt 1){throw ('Layout ou marca inválidos em '+$view.name)}
        $capture=Invoke-Cdp 'Page.captureScreenshot' @{format='png';captureBeyondViewport=$false}
        [IO.File]::WriteAllBytes($image,[Convert]::FromBase64String($capture.data))
        $results+=@{tela=$view.name;viewport=$m.viewport;largura_documento=$m.document;marca_carregada=$true}
    }
    $results | ConvertTo-Json -Depth 4 -Compress
}finally{
    if($socket){$socket.Dispose()}
    if($browser -and -not $browser.HasExited){Stop-Process -Id $browser.Id}
}
