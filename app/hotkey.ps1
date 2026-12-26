# Waits for Alt+G (item price) and Num 1 (stash tab). Each press takes exactly one screenshot, sends it to the local app to be read
# and shows the price in a small card above the item. Nothing is sent to the game.
# The card takes mouse clicks (tick mods, change numbers) but never takes the keyboard from the game.
param([string]$Picture, [string]$Preview, [string]$CheckFile, [string]$StashPicture)   # test modes: read a saved picture
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Windows.Forms, System.Drawing, PresentationCore
Add-Type -Namespace Poe -Name Keys -MemberDefinition @"
[DllImport("user32.dll")] public static extern short GetAsyncKeyState(int key);
[DllImport("user32.dll")] public static extern bool SetProcessDPIAware();
[DllImport("user32.dll")] public static extern void DisableProcessWindowsGhosting();
"@
Add-Type -WarningAction SilentlyContinue -IgnoreWarnings -ReferencedAssemblies System.Windows.Forms, System.Drawing -TypeDefinition @"
using System.Windows.Forms;
public class PoeCard : Form {
    public PoeCard() { FormBorderStyle = FormBorderStyle.None; ShowInTaskbar = false; StartPosition = FormStartPosition.Manual; TopMost = true; DoubleBuffered = true; }
    protected override bool ShowWithoutActivation { get { return true; } }
    protected override CreateParams CreateParams {
        get {
            CreateParams p = base.CreateParams;
            p.ExStyle |= 0x08000000 | 0x00000080 | 0x00080000 | 0x00000008; // no activate, tool, layered, topmost
            return p;
        }
    }
}
"@
$ESC = 0x1B
[void][Poe.Keys]::SetProcessDPIAware()
[Poe.Keys]::DisableProcessWindowsGhosting()
$ALT = 0x12
$G = 0x47
$NUM1 = 0x61      # numeric keypad 1, with Num Lock on
$DOT = 0xBE       # the ordinary period key, for laptops without a keypad (trial)
$Api = 'http://localhost/poe2/api.php?action='

function Send-Api($action, $data) {
    $body = $data | ConvertTo-Json -Compress -Depth 6
    Invoke-RestMethod -Uri ($Api + $action) -Method Post -Headers @{ 'X-App' = 'poe2' } -ContentType 'application/json' -Body $body -TimeoutSec 90
}

# A row is a list of pieces: text, or an icon file
function New-Text($text, $size, $color, [switch]$Bold, $hit, [switch]$Box, $width) { @{ text = [string]$text; size = $size; color = $color; bold = [bool]$Bold; hit = $hit; box = [bool]$Box; width = $width } }
function New-Money($money, $size, $color) {
    New-Text $money.amount $size $color -Bold
    if ($money.file -and (Test-Path -LiteralPath $money.file)) { @{ icon = $money.file; size = [int]($size * 1.5) } } else { New-Text $money.name $size $color }
}

# Currency icons come as WEBP, which only the newer Windows imaging reads
function Read-Icon($path) {
    $stream = [System.IO.MemoryStream]::new([System.IO.File]::ReadAllBytes($path))
    $decoder = [System.Windows.Media.Imaging.BitmapDecoder]::Create($stream, 'None', 'OnLoad')
    $encoder = [System.Windows.Media.Imaging.PngBitmapEncoder]::new()
    $encoder.Frames.Add($decoder.Frames[0])
    $png = [System.IO.MemoryStream]::new()
    $encoder.Save($png)
    return [System.Drawing.Image]::FromStream($png)
}

function Draw-Check($g, $x, $y, $size, $on, $k) {
    $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $r = 4 * $k; $d = 2 * $r
    $path = [System.Drawing.Drawing2D.GraphicsPath]::new()   # rounded square
    $path.AddArc([single]$x, [single]$y, [single]$d, [single]$d, 180, 90)
    $path.AddArc([single]($x + $size - $d), [single]$y, [single]$d, [single]$d, 270, 90)
    $path.AddArc([single]($x + $size - $d), [single]($y + $size - $d), [single]$d, [single]$d, 0, 90)
    $path.AddArc([single]$x, [single]($y + $size - $d), [single]$d, [single]$d, 90, 90)
    $path.CloseFigure()
    if ($on) {
        $g.FillPath([System.Drawing.SolidBrush]::new([System.Drawing.Color]::FromArgb(216, 172, 96)), $path)
        $pen = [System.Drawing.Pen]::new([System.Drawing.Color]::FromArgb(24, 20, 16), [single](2.6 * $k))
        $pen.StartCap = 'Round'; $pen.EndCap = 'Round'; $pen.LineJoin = 'Round'
        $points = [System.Drawing.PointF[]]@(
            [System.Drawing.PointF]::new([single]($x + $size * 0.22), [single]($y + $size * 0.53)),
            [System.Drawing.PointF]::new([single]($x + $size * 0.42), [single]($y + $size * 0.72)),
            [System.Drawing.PointF]::new([single]($x + $size * 0.78), [single]($y + $size * 0.30)))
        $g.DrawLines($pen, $points)
    } else {
        $g.FillPath([System.Drawing.SolidBrush]::new([System.Drawing.Color]::FromArgb(32, 28, 38)), $path)
        $g.DrawPath([System.Drawing.Pen]::new([System.Drawing.Color]::FromArgb(110, 104, 122), [single](1.5 * $k)), $path)
    }
    $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::Default
    $path.Dispose()
}

function New-CardImage($rows, [double]$k) {
    $measure = [System.Drawing.Graphics]::FromImage([System.Drawing.Bitmap]::new(1, 1))
    $format = [System.Drawing.StringFormat]::GenericTypographic.Clone()
    $format.FormatFlags = $format.FormatFlags -bor [System.Drawing.StringFormatFlags]::MeasureTrailingSpaces
    $layout = foreach ($row in $rows) {
        $width = 0; $height = 0
        $pieces = foreach ($p in $row) {
            if ($p.icon -or $p.check) { $w = $h = $p.size * $k; $font = $null }
            else {
                $style = if ($p.bold) { [System.Drawing.FontStyle]::Bold } else { [System.Drawing.FontStyle]::Regular }
                $font = [System.Drawing.Font]::new('Segoe UI', [single]($p.size * $k), $style, [System.Drawing.GraphicsUnit]::Pixel)
                $m = $measure.MeasureString($p.text, $font, 2000, $format); $w = $m.Width; $h = $font.GetHeight($measure)
                if ($p.box) { $w += 14 * $k; $h += 4 * $k }
                if ($p.width) { $w = $p.width * $k }
            }
            $width += $w + 6 * $k; if ($h -gt $height) { $height = $h }
            @{ p = $p; w = $w; h = $h; font = $font }
        }
        @{ pieces = @($pieces); w = $width - 6 * $k; h = $height + 3 * $k; left = ($row[0].hit -like 'tick:*') }
    }
    $pad = 14 * $k
    $w = [int](($layout | ForEach-Object { $_.w } | Measure-Object -Maximum).Maximum + 2 * $pad)
    $h = [int](($layout | ForEach-Object { $_.h } | Measure-Object -Sum).Sum + 2 * $pad)
    $bitmap = [System.Drawing.Bitmap]::new($w, $h)
    $g = [System.Drawing.Graphics]::FromImage($bitmap)
    $g.TextRenderingHint = [System.Drawing.Text.TextRenderingHint]::AntiAliasGridFit
    $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
    $g.Clear([System.Drawing.Color]::FromArgb(20, 18, 24))
    $g.DrawRectangle([System.Drawing.Pen]::new([System.Drawing.Color]::FromArgb(200, 160, 90), [single](2 * $k)), [single]$k, [single]$k, [single]($w - 2 * $k), [single]($h - 2 * $k))
    $y = $pad
    $script:hits = [System.Collections.ArrayList]::new()
    foreach ($row in $layout) {
        # A ticked mod gets a soft stripe behind its whole row
        if ($row.pieces[0].p.check -and $row.pieces[0].p.on) {
            $g.FillRectangle([System.Drawing.SolidBrush]::new([System.Drawing.Color]::FromArgb(34, 31, 45)), [single]($pad / 2), [single]($y - 1 * $k), [single]($w - $pad), [single]($row.h - 1 * $k))
        }
        $x = if ($row.left) { $pad } else { ($w - $row.w) / 2 }
        foreach ($piece in $row.pieces) {
            $top = $y + ($row.h - $piece.h) / 2
            if ($piece.p.check) {
                Draw-Check $g $x $top $piece.w $piece.p.on $k
            } elseif ($piece.p.icon) {
                $image = Read-Icon $piece.p.icon
                $g.DrawImage($image, [single]$x, [single]$top, [single]$piece.w, [single]$piece.h)
                $image.Dispose()
            } else {
                $brush = [System.Drawing.SolidBrush]::new([System.Drawing.ColorTranslator]::FromHtml($piece.p.color))
                $tx = $x; $ty = $top
                if ($piece.p.box) {
                    $g.FillRectangle([System.Drawing.SolidBrush]::new([System.Drawing.Color]::FromArgb(52, 46, 62)), [single]$x, [single]$top, [single]$piece.w, [single]$piece.h)
                    $text = $g.MeasureString($piece.p.text, $piece.font, 2000, $format)
                    $tx = $x + ($piece.w - $text.Width) / 2; $ty = $top + 2 * $k
                }
                $g.DrawString($piece.p.text, $piece.font, $brush, [single]$tx, [single]$ty, $format)
            }
            if ($piece.p.hit) {
                [void]$script:hits.Add(@{ id = $piece.p.hit; area = [System.Drawing.RectangleF]::new([single]($x - 3 * $k), [single]($top - 2 * $k), [single]($piece.w + 6 * $k), [single]($piece.h + 4 * $k)) })
            }
            $x += $piece.w + 6 * $k
        }
        $y += $row.h
    }
    $g.Dispose(); $measure.Dispose()
    return $bitmap
}

function Get-PriceRows($item, $check) {
    $rows = [System.Collections.ArrayList]::new()
    [void]$rows.Add(@((New-Text "$($item.name)  $($item.base)".Trim() 17 '#d8b370' -Bold), (New-Text '  ' 17 '#000000'), (New-Text 'X' 15 '#ff8a80' -Bold -Box -hit 'close')))
    if ($check.error) { [void]$rows.Add(@(New-Text $check.error 16 '#ff8a80')) }
    elseif (-not $check.shown) { [void]$rows.Add(@(New-Text 'No offers like this' 24 '#ffffff' -Bold)) }
    else {
        [void]$rows.Add(@(@(New-Text 'from' 20 '#bbbbbb') + @(New-Money $check.shown[0] 34 '#ffffff') + @(New-Text $check.shown[0].name 20 '#bbbbbb')))
        if ($check.usual) { [void]$rows.Add(@(@(New-Text 'usually about' 17 '#bbbbbb') + @(New-Money $check.usual 20 '#ffd98a'))) }
        $next = @($check.shown | Select-Object -Skip 1 -First 4)
        if ($next.Count) {
            $line = @(New-Text 'next:' 15 '#999999')
            foreach ($m in $next) { $line += @(New-Money $m 16 '#dddddd'); $line += New-Text ' ' 15 '#999999' }
            [void]$rows.Add($line)
        }
        [void]$rows.Add(@(New-Text "$($check.total) offers" 14 '#999999'))
        if ($check.note) { [void]$rows.Add(@(New-Text $check.note 14 '#ffb86c')) }
    }
    if ($check.rows) {
        [void]$rows.Add(@(New-Text 'Mods (click to tick, - + to change the minimum)' 13 '#777788'))
        $n = 0
        foreach ($r in $check.rows) {
            $color = if ($r.on) { '#c9d4ff' } else { '#70707c' }
            $label = [string]$r.text -replace '\s+', ' '
            if ($label.Length -gt 44) { $label = $label.Substring(0, 42) + '..' }
            $min = if ($null -eq $r.min) { '-' } else { "$($r.min)" }
            [void]$rows.Add(@(
                @{ check = $true; on = [bool]$r.on; size = 18; hit = "tick:$n" },
                (New-Text $label 14 $color -width 300 -hit "tick:$n"),
                (New-Text "$($r.value)" 14 '#d8b370' -Bold -width 40),
                (New-Text '-' 15 '#ffffff' -Bold -Box -width 24 -hit "minus:$n"),
                (New-Text $min 14 '#ffffff' -Box -width 46),
                (New-Text '+' 15 '#ffffff' -Bold -Box -width 24 -hit "plus:$n")))
            $n++
        }
        $match = @('all ticked', 'may miss 1 (not damage)', 'may miss 2 (not damage)')[[int]$check.match]
        $buttons = @((New-Text "Match: $match" 15 '#dddddd' -Box -hit 'match'), (New-Text '  Search  ' 16 '#ffd98a' -Bold -Box -hit 'search'))
        if ($check.url) { $buttons += New-Text 'Open on trade' 15 '#9ecbff' -Box -hit 'open' }
        [void]$rows.Add($buttons)
    }
    return , $rows.ToArray()
}

# Above the tooltip; beside it when there is no room; near the mouse when the tooltip is unknown
function Get-CardPlace($image, $area, $at, $mouse, [double]$k) {
    if ($at) {
        $x = $at.x - $image.Width / 2
        $y = $at.y - 24 * $k - $image.Height
        if ($y -lt 0) { $x = $at.x - 270 * $k - $image.Width; $y = [Math]::Max(0, $at.y - 20 * $k) }
    } else {
        $x = $mouse.X - $area.X - $image.Width / 2
        $y = $mouse.Y - $area.Y - $image.Height - 40 * $k
    }
    $x = [Math]::Max(0, [Math]::Min($x, $area.Width - $image.Width))
    $y = [Math]::Max(0, [Math]::Min($y, $area.Height - $image.Height))
    [System.Drawing.Point]::new([int]($area.X + $x), [int]($area.Y + $y))
}

$script:card = $null
$script:clicked = $null
$script:state = $null     # what the open card is about
function Hide-Card {
    if ($script:card) { $script:card.Close(); $script:card.Dispose(); $script:card = $null; [System.Windows.Forms.Application]::DoEvents() }
}
function Show-Card($rows, $area, $at, $mouse) {
    Hide-Card
    $k = $area.Height / 1080
    $image = New-CardImage $rows $k
    $form = [PoeCard]::new()
    $form.BackgroundImage = $image
    $form.Location = Get-CardPlace $image $area $at $mouse $k
    $form.Opacity = 0.97
    $form.add_MouseClick({
        param($sender, $e)
        foreach ($hit in $script:hits) { if ($hit.area.Contains([single]$e.X, [single]$e.Y)) { $script:clicked = $hit.id; break } }
    })
    $form.Show()
    $form.ClientSize = $image.Size
    $form.Refresh()
    [System.Windows.Forms.Application]::DoEvents()
    $script:card = $form
}
# Same window, new content: it stays where it is while being edited
function Update-Card {
    $s = $script:state
    $image = New-CardImage (Get-PriceRows $s.item $s.check) ($s.area.Height / 1080)
    $form = $script:card
    $form.BackgroundImage = $image
    $form.ClientSize = $image.Size
    $form.Top = [Math]::Max($s.area.Y, [Math]::Min($form.Top, $s.area.Bottom - $image.Height))
    $form.Refresh()
    [System.Windows.Forms.Application]::DoEvents()
}

function Invoke-CardAction($action) {
    $s = $script:state
    if ($action -eq 'close') { Hide-Card; return }
    if ($action -eq 'open') {
        if ($s.check.url -like 'https://www.pathofexile.com/*') { Start-Process $s.check.url }
        return
    }
    $kind, $n = $action.Split(':')
    if ($kind -eq 'search') {
        $edit = @{ match = [int]$s.check.match; mods = @($s.check.rows | ForEach-Object { @{ i = $_.i; on = [bool]$_.on; min = $_.min } }) }
        $old = $s.check
        $s.check = [pscustomobject]@{ error = 'Searching...'; rows = $old.rows; match = $old.match }
        Update-Card
        try { $s.check = Send-Api 'autoprice' @{ id = $s.id; edit = $edit } }
        catch {
            $message = if ($_.ErrorDetails.Message) { try { ($_.ErrorDetails.Message | ConvertFrom-Json).error } catch { $_.ErrorDetails.Message } } else { $_.Exception.Message }
            $s.check = [pscustomobject]@{ error = $message; rows = $old.rows; match = $old.match }
        }
    } elseif ($kind -eq 'match') {
        $s.check.match = ([int]$s.check.match + 1) % 3
    } else {
        $r = $s.check.rows[[int]$n]
        if ($kind -eq 'tick') { $r.on = -not $r.on }
        else {
            $step = [Math]::Max(1, [Math]::Round([Math]::Abs([double]$r.value) * 0.05))
            if ($kind -eq 'minus') { $step = -$step }
            $r.min = [double]$r.min + $step
            $r.on = $true
        }
    }
    Update-Card
}

# Only the stash window (left side of the screen) is sent, so the inventory and the HUD are not counted
function Get-StashImage($bitmap) {
    $h = $bitmap.Height
    $part = [System.Drawing.Rectangle]::new(0, [int]($h * 0.05), [int][Math]::Min($bitmap.Width, $h * 0.625), [int]($h * 0.78))
    # Cut out pixel for pixel: resizing blurs the count digits (134 was read as 13). The server gets the scale instead.
    $out = $bitmap.Clone($part, $bitmap.PixelFormat)
    $memory = [System.IO.MemoryStream]::new()
    $out.Save($memory, [System.Drawing.Imaging.ImageFormat]::Png)
    [System.IO.File]::WriteAllBytes((Join-Path $PSScriptRoot 'data\last_stash.png'), $memory.ToArray())   # the last one only, for checking mistakes
    $out.Dispose()
    return [Convert]::ToBase64String($memory.ToArray())
}
function Get-StashRows($r) {
    $rows = @(, @((New-Text "Uploaded to $($r.name)" 22 '#d8b370' -Bold)))
    return , $rows
}
function Read-ErrorText($failure) {
    if ($failure.ErrorDetails.Message) { try { return ($failure.ErrorDetails.Message | ConvertFrom-Json).error } catch { return $failure.ErrorDetails.Message } }
    return $failure.Exception.Message
}

if ($StashPicture) {   # nothing is saved
    $source = [System.Drawing.Bitmap]::new($StashPicture)
    try { $answer = Send-Api 'stash' @{ image = (Get-StashImage $source); tab = ''; hotkey = $true; dry = $true; scale = $source.Height / 1080 } }
    catch { "refused: $(Read-ErrorText $_)"; return }
    "$($answer.name): $($answer.stacks) stacks, $($answer.unsure) unsure, $($answer.divine) divine"
    $card = New-CardImage (Get-StashRows $answer) 1
    "card $($card.Width)x$($card.Height)"
    return
}

if ($Picture) {
    $bytes = [System.IO.File]::ReadAllBytes($Picture)
    $scan = Send-Api 'read' @{ image = [Convert]::ToBase64String($bytes); overlay = $true }
    $check = if ($CheckFile) { Get-Content -LiteralPath $CheckFile -Raw | ConvertFrom-Json } else { Send-Api 'autoprice' @{ id = $scan.id } }
    $source = [System.Drawing.Image]::FromFile($Picture)
    $area = [System.Drawing.Rectangle]::new(0, 0, $source.Width, $source.Height)
    $k = $area.Height / 1080
    $image = New-CardImage (Get-PriceRows $scan.item $check) $k
    $result = [System.Drawing.Bitmap]::new($source.Width, $source.Height)
    $g = [System.Drawing.Graphics]::FromImage($result)
    $g.DrawImage($source, $area)
    $g.DrawImage($image, [System.Drawing.Rectangle]::new((Get-CardPlace $image $area $scan.item.at $null $k), $image.Size))
    $result.Save($Preview, [System.Drawing.Imaging.ImageFormat]::Png)
    $g.Dispose(); $source.Dispose()
    "card $($image.Width)x$($image.Height)"
    # Also make sure the real window opens on this machine
    $screen = [System.Windows.Forms.Screen]::PrimaryScreen.Bounds
    $script:state = @{ id = $scan.id; item = $scan.item; check = $check; area = $screen }
    Show-Card (Get-PriceRows $scan.item $check) $screen $scan.item.at ([System.Windows.Forms.Cursor]::Position)
    $click = $script:card.GetType().GetMethod('OnMouseClick', [System.Reflection.BindingFlags]'Instance,NonPublic')
    foreach ($id in 'tick:0', 'minus:1', 'match') {
        $area = ($script:hits | Where-Object { $_.id -eq $id } | Select-Object -First 1).area
        [void]$click.Invoke($script:card, @([System.Windows.Forms.MouseEventArgs]::new('Left', 1, [int]($area.X + $area.Width / 2), [int]($area.Y + $area.Height / 2), 0)))
        $got = $script:clicked; $script:clicked = $null
        if ($got) { Invoke-CardAction $got }
        "click $id -> $got | row0 on=$($script:state.check.rows[0].on) row1 min=$($script:state.check.rows[1].min) match=$($script:state.check.match)"
    }
    Start-Sleep -Milliseconds 800
    "window shown: $($script:card.Visible) at $($script:card.Location)"
    Hide-Card
    return
}

Write-Host 'PoE2 item scan is ready.'
Write-Host 'In game: hold Alt over an item and, still holding it, press G. The price shows above the item.'
Write-Host 'With a stash tab open, press the period key (.) or Num 1 to add it to the Stash.'
Write-Host 'The browser is not needed. Keep this window and XAMPP (Apache, MySQL) running; close it to stop.'
$down = $false
$stashDown = $false
$shownAt = $null
while ($true) {
    $pressed = ([Poe.Keys]::GetAsyncKeyState($ALT) -band 0x8000) -ne 0 -and ([Poe.Keys]::GetAsyncKeyState($G) -band 0x8000) -ne 0
    if ($pressed -and -not $down) {
        $mouse = [System.Windows.Forms.Cursor]::Position
        # The screen the mouse is on, so a game on a second monitor works too
        $area = [System.Windows.Forms.Screen]::FromPoint($mouse).Bounds
        $item = $null
        try {
            Hide-Card   # it must not cover the tooltip on the screenshot
            Start-Sleep -Milliseconds 30
            $bitmap = [System.Drawing.Bitmap]::new($area.Width, $area.Height)
            $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
            $graphics.CopyFromScreen($area.Location, [System.Drawing.Point]::Empty, $area.Size)
            $memory = [System.IO.MemoryStream]::new()
            $bitmap.Save($memory, [System.Drawing.Imaging.ImageFormat]::Png)
            $graphics.Dispose(); $bitmap.Dispose()
            [Console]::Beep(880, 80)
            $scan = Send-Api 'read' @{ image = [Convert]::ToBase64String($memory.ToArray()); overlay = $true }
            $item = $scan.item
            Write-Host "$(Get-Date -Format HH:mm:ss)  read: $($item.name) $($item.base)"
            Show-Card @(@(New-Text "$($item.name)  $($item.base)".Trim() 17 '#d8b370' -Bold), @(New-Text 'Checking the price...' 20 '#ffffff')) $area $item.at $mouse
            $check = Send-Api 'autoprice' @{ id = $scan.id }
            $script:state = @{ id = $scan.id; item = $item; check = $check; area = $area }
            Show-Card (Get-PriceRows $item $check) $area $item.at $mouse
        } catch {
            $message = if ($_.ErrorDetails.Message) { try { ($_.ErrorDetails.Message | ConvertFrom-Json).error } catch { $_.ErrorDetails.Message } } else { $_.Exception.Message }
            Write-Host "$(Get-Date -Format HH:mm:ss)  failed: $message"
            Show-Card @(, @(New-Text $message 17 '#ff8a80')) $area $item.at $mouse
            [Console]::Beep(220, 250)
        }
        $shownAt = Get-Date
        $script:clicked = $null
    }
    $down = $pressed
    $stash = (([Poe.Keys]::GetAsyncKeyState($NUM1) -bor [Poe.Keys]::GetAsyncKeyState($DOT)) -band 0x8000) -ne 0
    if ($stash -and -not $stashDown) {
        $mouse = [System.Windows.Forms.Cursor]::Position
        $area = [System.Windows.Forms.Screen]::FromPoint($mouse).Bounds
        $place = @{ x = $area.Width / 2; y = 260 * $area.Height / 1080 }   # top middle of the screen
        try {
            Hide-Card
            Start-Sleep -Milliseconds 30
            $bitmap = [System.Drawing.Bitmap]::new($area.Width, $area.Height)
            $graphics = [System.Drawing.Graphics]::FromImage($bitmap)
            $graphics.CopyFromScreen($area.Location, [System.Drawing.Point]::Empty, $area.Size)
            $image = Get-StashImage $bitmap
            $scale = $area.Height / 1080
            $graphics.Dispose(); $bitmap.Dispose()
            [Console]::Beep(660, 80)
            Show-Card @(, @(New-Text 'Counting the stash tab...' 20 '#ffffff')) $area $place $mouse
            $answer = Send-Api 'stash' @{ image = $image; tab = ''; hotkey = $true; scale = $scale }
            Write-Host "$(Get-Date -Format HH:mm:ss)  stash: $($answer.name) $($answer.divine) divine"
            Show-Card (Get-StashRows $answer) $area $place $mouse
        } catch {
            $message = Read-ErrorText $_
            Write-Host "$(Get-Date -Format HH:mm:ss)  failed: $message"
            $lines = @([regex]::Matches($message, '.{1,60}(\s|$)') | ForEach-Object { , @(New-Text $_.Value.Trim() 17 '#ff8a80') })
            Show-Card $lines $area $place $mouse
            [Console]::Beep(220, 250)
        }
        # no buttons on this card: it leaves by itself after 8 seconds
        $shownAt = (Get-Date).AddSeconds(-112)
        $script:clicked = $null
    }
    $stashDown = $stash
    if ($script:card) {
        [System.Windows.Forms.Application]::DoEvents()
        if ($script:clicked) {
            $action = $script:clicked; $script:clicked = $null
            try { Invoke-CardAction $action } catch { Write-Host "failed: $($_.Exception.Message)" }
            $shownAt = Get-Date
        }
        if (([Poe.Keys]::GetAsyncKeyState($ESC) -band 0x8000) -ne 0 -or ((Get-Date) - $shownAt).TotalSeconds -gt 120) { Hide-Card }
    }

    Start-Sleep -Milliseconds 40
}