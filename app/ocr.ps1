param([Parameter(Mandatory)][string]$Path, [string]$Rows, [double]$Center, [double]$Unit = 1, [switch]$Serve)
# Reads text from a picture with the OCR built into Windows. Nothing leaves this computer.
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$null = [Windows.Storage.StorageFile, Windows.Storage, ContentType = WindowsRuntime]
$null = [Windows.Media.Ocr.OcrEngine, Windows.Foundation, ContentType = WindowsRuntime]
$null = [Windows.Graphics.Imaging.BitmapDecoder, Windows.Graphics, ContentType = WindowsRuntime]
$null = [Windows.Globalization.Language, Windows.Foundation, ContentType = WindowsRuntime]

$asTask = [System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' } | Select-Object -First 1
function Wait-Result($operation, [type]$type) {
    $task = $asTask.MakeGenericMethod($type).Invoke($null, @($operation))
    $null = $task.Wait(20000)
    $task.Result
}

$engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage([Windows.Globalization.Language]::new('en-US'))
if (-not $engine) { $engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages() }
if (-not $engine) { throw 'No OCR language is installed in Windows.' }

function Read-Words($bitmapPath, [double]$zoom) {
$file = Wait-Result ([Windows.Storage.StorageFile]::GetFileFromPathAsync($bitmapPath)) ([Windows.Storage.StorageFile])
$stream = Wait-Result ($file.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
$decoder = Wait-Result ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])

$max = [Windows.Media.Ocr.OcrEngine]::MaxImageDimension
$scale = [Math]::Min($zoom, $max / [Math]::Max($decoder.PixelWidth, $decoder.PixelHeight))
$transform = [Windows.Graphics.Imaging.BitmapTransform]::new()
$transform.ScaledWidth = [uint32]($decoder.PixelWidth * $scale)
$transform.ScaledHeight = [uint32]($decoder.PixelHeight * $scale)
$transform.InterpolationMode = [Windows.Graphics.Imaging.BitmapInterpolationMode]::Fant
$bitmap = Wait-Result ($decoder.GetSoftwareBitmapAsync(
    [Windows.Graphics.Imaging.BitmapPixelFormat]::Bgra8, [Windows.Graphics.Imaging.BitmapAlphaMode]::Premultiplied,
    $transform, [Windows.Graphics.Imaging.ExifOrientationMode]::IgnoreExifOrientation,
    [Windows.Graphics.Imaging.ColorManagementMode]::DoNotColorManage)) ([Windows.Graphics.Imaging.SoftwareBitmap])
$result = Wait-Result ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
$stream.Dispose()

$words = foreach ($line in $result.Lines) {
    foreach ($word in $line.Words) {
        $r = $word.BoundingRect
        [pscustomobject]@{ t = $word.Text; x = [int]($r.X / $scale); y = [int]($r.Y / $scale); w = [int]($r.Width / $scale); h = [int]($r.Height / $scale) }
    }
}
    @{ width = [int]$decoder.PixelWidth; words = @($words) }
}

if ($Serve) {
    # One process for both passes (starting PowerShell costs over a second): the caller
    # gets the words, then says which lines to read again
    [Console]::Out.WriteLine((ConvertTo-Json -Compress -Depth 4 -InputObject (Read-Words $Path 2.0)))
    [Console]::Out.Flush()
    $ask = [Console]::In.ReadLine()
    if (-not $ask) { return }
    $Rows, $Center, $Unit = $ask.Trim().Split(' ')
} elseif (-not $Rows) { ConvertTo-Json -Compress -Depth 4 -InputObject (Read-Words $Path 2.0); return }

# Second pass: each mod line cut out on its own and prepared in several ways, because
# a number which one version loses is usually read from another
Add-Type -AssemblyName System.Drawing
$ys = $Rows.Split(',') | ForEach-Object { [double]$_ }
$w = [int](420 * $Unit); $h = [int](24 * $Unit); $gap = 30
$versions = @(
    @{ zoom = 1.5; interp = 'HighQualityBicubic'; matrix = $null; back = 'Black' },
    @{ zoom = 1.5; interp = 'NearestNeighbor'; matrix = @(-0.4, -0.4, -0.6, 1.05); back = 'White' },
    @{ zoom = 2; interp = 'NearestNeighbor'; matrix = @(-0.4, -0.4, -0.6, 1.05); back = 'White' },
    @{ zoom = 2; interp = 'NearestNeighbor'; matrix = @(0.6, 0, -1, 1); back = 'White' },
    @{ zoom = 2; interp = 'NearestNeighbor'; matrix = @(1.2, 0, -2, 1); back = 'White' },
    @{ zoom = 3; interp = 'HighQualityBicubic'; matrix = @(-0.9, -0.9, 0, 1.1); back = 'White' }
)
$source = [System.Drawing.Image]::FromFile($Path)
$temp = "$Path.rows.png"
$all = foreach ($v in $versions) {
    $z = $v.zoom; $step = $h + $gap
    $canvas = [System.Drawing.Bitmap]::new([int](($w + 40) * $z), [int]($step * $z * $ys.Count))
    $g = [System.Drawing.Graphics]::FromImage($canvas)
    $g.Clear([System.Drawing.Color]::($v.back))
    $g.InterpolationMode = $v.interp
    $attributes = [System.Drawing.Imaging.ImageAttributes]::new()
    if ($v.matrix) {
        $m = [System.Drawing.Imaging.ColorMatrix]::new()
        $r, $gr, $b, $add = $v.matrix
        $m.Matrix00 = $r; $m.Matrix01 = $r; $m.Matrix02 = $r
        $m.Matrix10 = $gr; $m.Matrix11 = $gr; $m.Matrix12 = $gr
        $m.Matrix20 = $b; $m.Matrix21 = $b; $m.Matrix22 = $b
        $m.Matrix40 = $add; $m.Matrix41 = $add; $m.Matrix42 = $add
        $attributes.SetColorMatrix($m)
    }
    for ($i = 0; $i -lt $ys.Count; $i++) {
        $to = [System.Drawing.Rectangle]::new([int](20 * $z), [int](($i * $step + $gap / 2) * $z), [int]($w * $z), [int]($h * $z))
        $g.DrawImage($source, $to, [int]($Center - $w / 2), [int]($ys[$i] - $h / 2), $w, $h, [System.Drawing.GraphicsUnit]::Pixel, $attributes)
    }
    $canvas.Save($temp, [System.Drawing.Imaging.ImageFormat]::Png)
    $g.Dispose(); $canvas.Dispose()
    $found = (Read-Words $temp 1.0).words
    $texts = for ($i = 0; $i -lt $ys.Count; $i++) {
        $top = $i * $step * $z; $bottom = ($i + 1) * $step * $z
        (@($found | Where-Object { $_.y + $_.h / 2 -ge $top -and $_.y + $_.h / 2 -lt $bottom } | Sort-Object x | ForEach-Object { $_.t }) -join ' ')
    }
    , @($texts)
}
$source.Dispose()
Remove-Item -LiteralPath $temp -Confirm:$false
ConvertTo-Json -Compress -Depth 4 -InputObject @{ variants = @($all) }
