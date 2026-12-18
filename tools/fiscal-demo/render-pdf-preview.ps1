param(
    [Parameter(Mandatory = $true)][string]$InputPdf,
    [Parameter(Mandatory = $true)][string]$OutputPng
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Runtime.WindowsRuntime

$asTask = [System.WindowsRuntimeSystemExtensions].GetMethods() |
    Where-Object {
        $_.Name -eq 'AsTask' -and $_.IsGenericMethodDefinition -and
        $_.GetGenericArguments().Count -eq 1 -and $_.GetParameters().Count -eq 1 -and
        $_.GetParameters()[0].ParameterType.Name.StartsWith('IAsyncOperation')
    } | Select-Object -First 1
$asAction = [System.WindowsRuntimeSystemExtensions].GetMethods() |
    Where-Object {
        $_.Name -eq 'AsTask' -and -not $_.IsGenericMethodDefinition -and
        $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction'
    } | Select-Object -First 1

$fileType = [Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime]
$pdfType = [Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime]
$streamType = [Windows.Storage.Streams.InMemoryRandomAccessStream,Windows.Storage.Streams,ContentType=WindowsRuntime]
$optionsType = [Windows.Data.Pdf.PdfPageRenderOptions,Windows.Data.Pdf,ContentType=WindowsRuntime]
$absoluteInput = (Resolve-Path -LiteralPath $InputPdf).Path
$fileTask = $asTask.MakeGenericMethod($fileType).Invoke($null, @($fileType::GetFileFromPathAsync($absoluteInput)))
$fileTask.Wait()
$pdfTask = $asTask.MakeGenericMethod($pdfType).Invoke($null, @($pdfType::LoadFromFileAsync($fileTask.Result)))
$pdfTask.Wait()
$pdf = $pdfTask.Result
if ($pdf.PageCount -ne 1) {
    throw "Expected a one-page fiscal PDF; found $($pdf.PageCount) pages."
}

$page = $pdf.GetPage(0)
$memory = [Activator]::CreateInstance($streamType)
$options = [Activator]::CreateInstance($optionsType)
$options.DestinationWidth = 1224
$renderTask = $asAction.Invoke($null, @($page.RenderToStreamAsync($memory, $options)))
$renderTask.Wait()
$source = [System.IO.WindowsRuntimeStreamExtensions]::AsStream($memory)
$source.Position = 0
$absoluteOutput = [System.IO.Path]::GetFullPath($OutputPng)
$target = [System.IO.File]::Create($absoluteOutput)
try {
    $source.CopyTo($target)
} finally {
    $target.Dispose()
    $source.Dispose()
    $memory.Dispose()
    $page.Dispose()
}
Write-Output "Rendered 1 PDF page to $absoluteOutput"
[Environment]::Exit(0)
