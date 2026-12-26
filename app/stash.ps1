param([Parameter(Mandatory)][string]$Path, [string]$Icons, [string]$Digits, [switch]$Learn, [double]$Scale)
# Finds the stack counts on a stash screenshot and matches the icon under each one.
# Works on a picture only; nothing leaves this computer.
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [Text.Encoding]::UTF8
Add-Type -AssemblyName System.Drawing, PresentationCore
Add-Type -ReferencedAssemblies System.Drawing -TypeDefinition @"
using System;
using System.Collections.Generic;
using System.Drawing;
using System.Drawing.Imaging;
using System.Runtime.InteropServices;

public class Pix {
    public int W, H; public byte[] D;
    public Pix(Bitmap b) {
        W = b.Width; H = b.Height; D = new byte[W * H * 4];
        var bits = b.LockBits(new Rectangle(0, 0, W, H), ImageLockMode.ReadOnly, PixelFormat.Format32bppArgb);
        Marshal.Copy(bits.Scan0, D, 0, D.Length); b.UnlockBits(bits);
    }
}

public class Blob { public int X, Y, W, H; public double[] Shape; public char Digit; public double Error; }

public class Hit { public int Index; public double Error; }

public static class Stash {
    // Every icon at a few offsets, then the best ones again more closely. Sorted, best first.
    public static Hit[] Match(Pix slot, Pix[] icons, double k) {
        var all = new Hit[icons.Length]; var bx = new int[icons.Length]; var by = new int[icons.Length];
        System.Threading.Tasks.Parallel.For(0, icons.Length, i => {
            int centre = (slot.W - icons[i].W) / 2; double best = 999;
            for (int dy = -4; dy <= 4; dy += 2) for (int dx = -4; dx <= 4; dx += 2) {
                double e = Compare(slot, icons[i], centre + dx, centre + dy, k);
                if (e < best) { best = e; bx[i] = centre + dx; by[i] = centre + dy; }
            }
            all[i] = new Hit { Index = i, Error = best };
        });
        var sorted = (Hit[])all.Clone(); Array.Sort(sorted, (a, b) => a.Error.CompareTo(b.Error));
        for (int n = 0; n < Math.Min(90, sorted.Length); n++) {
            var h = sorted[n];
            for (int dy = -2; dy <= 2; dy++) for (int dx = -2; dx <= 2; dx++)
                h.Error = Math.Min(h.Error, Compare(slot, icons[h.Index], bx[h.Index] + dx, by[h.Index] + dy, k));
        }
        Array.Sort(sorted, (a, b) => a.Error.CompareTo(b.Error));
        return sorted;
    }
    public static int Nearest(Blob b, double[][] shapes, double[] ratios, out double distance) {
        int best = -1; distance = 9;
        for (int t = 0; t < shapes.Length; t++) {
            double d = 0;
            for (int i = 0; i < 96; i++) d += Math.Abs(b.Shape[i] - shapes[t][i]);
            d = d / 96 + 0.25 * Math.Abs((double)b.W / b.H - ratios[t]);
            if (d < distance) { distance = d; best = t; }
        }
        return best;
    }
    static bool White(Pix p, int x, int y) {
        int i = (y * p.W + x) * 4; int b = p.D[i], g = p.D[i + 1], r = p.D[i + 2];
        int max = Math.Max(r, Math.Max(g, b)), min = Math.Min(r, Math.Min(g, b));
        return min > 165 && max - min < 50;
    }
    // Connected white shapes of the height of a count digit
    public static List<Blob> Blobs(Pix p, double k) {
        var seen = new bool[p.W * p.H]; var found = new List<Blob>(); var stack = new Stack<int>();
        for (int y = 0; y < p.H; y++) for (int x = 0; x < p.W; x++) {
            if (seen[y * p.W + x] || !White(p, x, y)) continue;
            var points = new List<int>(); stack.Push(y * p.W + x); seen[y * p.W + x] = true;
            int x0 = x, x1 = x, y0 = y, y1 = y;
            while (stack.Count > 0) {
                int at = stack.Pop(); points.Add(at); int cx = at % p.W, cy = at / p.W;
                x0 = Math.Min(x0, cx); x1 = Math.Max(x1, cx); y0 = Math.Min(y0, cy); y1 = Math.Max(y1, cy);
                for (int dy = -1; dy <= 1; dy++) for (int dx = -1; dx <= 1; dx++) {
                    int nx = cx + dx, ny = cy + dy;
                    if (nx < 0 || ny < 0 || nx >= p.W || ny >= p.H || seen[ny * p.W + nx] || !White(p, nx, ny)) continue;
                    seen[ny * p.W + nx] = true; stack.Push(ny * p.W + nx);
                }
            }
            int w = x1 - x0 + 1, h = y1 - y0 + 1;
            if (h < 8 * k || h > 17 * k || w > 12 * k || points.Count < 10 * k * k) continue;
            var shape = new double[8 * 12];   // 8 x 12 grid, how much of each square is white
            var on = new HashSet<int>(points);
            for (int gy = 0; gy < 12; gy++) for (int gx = 0; gx < 8; gx++) {
                int hit = 0;
                for (int sy = 0; sy < 3; sy++) for (int sx = 0; sx < 3; sx++) {
                    int px = x0 + (int)((gx + (sx + 0.5) / 3) * w / 8), py = y0 + (int)((gy + (sy + 0.5) / 3) * h / 12);
                    if (on.Contains(py * p.W + px)) hit++;
                }
                shape[gy * 8 + gx] = hit / 9.0;
            }
            found.Add(new Blob { X = x0, Y = y0, W = w, H = h, Shape = shape });
        }
        return found;
    }

    // Icon, already drawn at the wanted size, against the slot: mean colour difference where the icon is solid
    public static double Compare(Pix slot, Pix icon, int ox, int oy, double k) {
        long sum = 0; int n = 0;
        for (int y = 0; y < icon.H; y += 2) for (int x = 0; x < icon.W; x += 2) {
            int i = (y * icon.W + x) * 4;
            if (icon.D[i + 3] < 220) continue;
            int sx = ox + x, sy = oy + y;
            if (sx < 0 || sy < 0 || sx >= slot.W || sy >= slot.H) { sum += 200; n++; continue; }
            if (sx < 32 * k && sy < 20 * k) continue;   // the count is written over this corner
            int j = (sy * slot.W + sx) * 4;
            sum += Math.Abs(slot.D[j] - icon.D[i]) + Math.Abs(slot.D[j + 1] - icon.D[i + 1]) + Math.Abs(slot.D[j + 2] - icon.D[i + 2]);
            n++;
        }
        return n < 50 ? 999 : sum / 3.0 / n;
    }
}
"@

function Read-Bitmap($file) {
    $stream = [IO.MemoryStream]::new([IO.File]::ReadAllBytes($file))
    $decoder = [System.Windows.Media.Imaging.BitmapDecoder]::Create($stream, 'None', 'OnLoad')
    $encoder = [System.Windows.Media.Imaging.PngBitmapEncoder]::new()
    $encoder.Frames.Add($decoder.Frames[0])
    $png = [IO.MemoryStream]::new(); $encoder.Save($png)
    [System.Drawing.Bitmap]::new($png)
}
function Resize($image, $x, $y, $w, $h, $toW, $toH) {
    $b = [System.Drawing.Bitmap]::new([int]$toW, [int]$toH)
    $g = [System.Drawing.Graphics]::FromImage($b)
    $g.InterpolationMode = 'HighQualityBicubic'; $g.PixelOffsetMode = 'HighQuality'
    $g.DrawImage($image, [System.Drawing.Rectangle]::new(0, 0, [int]$toW, [int]$toH), [int]$x, [int]$y, [int]$w, [int]$h, 'Pixel')
    $g.Dispose(); $b
}

$picture = Read-Bitmap $Path
# A cut-out of the stash panel is about 640 px wide at 1080p; a whole screen is judged by its height
$k = if ($Scale -gt 0) { $Scale } elseif ($picture.Width -gt 1.4 * $picture.Height) { $picture.Height / 1080 } else { 1.0 }
# Everything is read at the 1080p size, which the digits and the icon sizes were measured at
if (-not $Learn -and [Math]::Abs($k - 1) -gt 0.01) { $picture = Resize $picture 0 0 $picture.Width $picture.Height ($picture.Width / $k) ($picture.Height / $k); $k = 1.0 }
$pix = [Pix]::new($picture)
$blobs = [Stash]::Blobs($pix, $k)

if ($Learn) { $blobs | ForEach-Object { @{ x = $_.X; y = $_.Y; w = $_.W; h = $_.H; shape = $_.Shape } } | ConvertTo-Json -Compress -Depth 3; return }

$templates = Get-Content -LiteralPath $Digits -Raw | ConvertFrom-Json
# Compared in C#: with templates for several screen sizes a PowerShell loop takes most of a minute
$shapes = [double[][]]@($templates | ForEach-Object { , [double[]]$_.shape })
$ratios = [double[]]@($templates | ForEach-Object { $_.ratio })
$read = foreach ($b in $blobs) {
    $distance = 0.0
    $best = [Stash]::Nearest($b, $shapes, $ratios, [ref]$distance)
    if ($distance -lt 0.2) { $b.Digit = [char][string]$templates[$best].digit; $b.Error = $distance; $b }
}
# Digits standing side by side make one number
$numbers = [System.Collections.ArrayList]::new()
foreach ($d in ($read | Sort-Object X)) {
    $near = $numbers | Where-Object { [Math]::Abs($_.y - $d.Y) -le 3 * $k -and $d.X - $_.end -ge -1 -and $d.X - $_.end -le 5 * $k } | Select-Object -First 1
    if ($near) { $near.text += $d.Digit; $near.end = $d.X + $d.W }
    else { [void]$numbers.Add(@{ x = $d.X; y = $d.Y; end = $d.X + $d.W; text = [string]$d.Digit }) }
}

# The II / III mark of the stronger orbs sits low on the right of its slot
$marks = @{}
$counts = foreach ($n in $numbers) {
    $owner = if ($n.text -match '^1{2,3}$') {
        $numbers | Where-Object { $n.x - $_.x -gt 14 * $k -and $n.x - $_.x -lt 44 * $k -and $n.y - $_.y -gt 20 * $k -and $n.y - $_.y -lt 40 * $k } | Select-Object -First 1
    }
    if ($owner) { $marks["$($owner.x),$($owner.y)"] = $n.text.Length } else { $n }
}

$size = [int](50 * $k)
$manifest = Get-Content -LiteralPath $Icons -Raw | ConvertFrom-Json   # assigned first: PS 5.1 would loop over the array as one thing
$art = foreach ($file in $manifest) {
    try { $image = Read-Bitmap $file.file } catch { continue }
    foreach ($s in 0.9, 0.98, 1.06) {
        $scaled = Resize $image 0 0 $image.Width $image.Height ($size * $s) ($size * $s)
        @{ id = $file.id; pix = [Pix]::new($scaled); size = $scaled.Width }
        $scaled.Dispose()
    }
    $image.Dispose()
}

$pictures = [Pix[]]@($art | ForEach-Object { $_.pix })
$slots = foreach ($n in $counts) {
    # The number starts a few pixels inside the top left corner of its slot
    $left = [int]($n.x - 8 * $k); $top = [int]($n.y - 8 * $k)
    $crop = Resize $picture $left $top $size $size $size $size
    $hits = [Stash]::Match([Pix]::new($crop), $pictures, $k)
    $first = $art[$hits[0].Index].id
    $next = $hits | Where-Object { $art[$_.Index].id -ne $first } | Select-Object -First 1
    # Far from every icon: a bright spot in the artwork, not a number on an item
    if ($hits[0].Error -gt 48) { $crop.Dispose(); continue }
    $memory = [IO.MemoryStream]::new(); $crop.Save($memory, [System.Drawing.Imaging.ImageFormat]::Png); $crop.Dispose()
    @{ x = $left; y = $top; count = [int]$n.text; id = $first; error = [Math]::Round($hits[0].Error, 1)
       second = $art[$next.Index].id; margin = [Math]::Round($next.Error - $hits[0].Error, 1)
       tier = 1 + [Math]::Max(0, [int]$marks["$($n.x),$($n.y)"] - 1); crop = [Convert]::ToBase64String($memory.ToArray()) }
}
$picture.Dispose()
ConvertTo-Json -Compress -Depth 4 -InputObject @{ slots = @($slots) }
