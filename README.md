<p align="center">
  <img src="logo.svg" alt="Exile Vault Cloud logo" width="128">
</p>

<h1 align="center">Exile Vault Cloud</h1>

<p align="center">
  <b>Made for GeForce NOW players of Path of Exile 2</b><br>
  Price check, stash value and market tools that run on your own computer.
</p>

<p align="center">
  <img src="promo/exile-vault-cloud-1920x1080.png" alt="Overview of Exile Vault Cloud">
</p>

> **No `.exe` file.** The app is plain PHP, JavaScript, PowerShell and one small `.bat` file.
> You can read every line before you run it, and scan it with any antivirus.
> See [Is it safe?](#is-it-safe)

**Contents:** [Why](#why) · [In-game price check](#1-in-game-price-check) · [Shop](#2-shop-search-like-on-trade) ·
[Favorites](#3-favorites-and-price-alerts) · [Stash](#4-stash-value) · [Currency](#5-currency-rates) ·
[Builds](#6-build-comparer) · [Is it safe?](#is-it-safe) · [Installation](#installation)

![Dashboard](docs/dashboard.png)

## Why

On GeForce NOW the game runs in the cloud, so tools that copy an item from the game do not help.
Exile Vault Cloud reads a picture of your screen instead, with the text recognition built into Windows.

## 1. In-game price check

Start `gfn-scan.bat`. In the game hold `Alt` over an item and press `G`.
A small card shows the cheapest offers. On the card you can tick bonuses, change minimum values,
search again and open the search on the official trade site. `Esc` closes it.

![Price card above an item](docs/price-check.png)

Without the hotkey you can use the **Paste item** page: paste a screenshot with `Ctrl+V`,
choose a picture, or share the game window.

![Paste item page](docs/paste.png)

## 2. Shop: search like on trade

Type an item name or pick a category, then a base.

![Searching for an item](docs/search.png)

**Prefixes, suffixes, implicits.** The list of bonuses shows only what can roll on the chosen item,
grouped, with the possible range. Use the buttons to see one group.

![Prefixes of a ring](docs/prefix.png)

![Suffixes of a ring](docs/suffix.png)

**Uniques.** Choose a unique to see its picture and bonuses. Its fixed bonuses are added to the search,
unticked, so you decide which ones matter. Random bonuses are left for you to pick.

![A unique item with its bonuses](docs/unique.png)

Also here: stat groups (all, at least X, none) and the trade filters.

## 3. Favorites and price alerts

Save a search and see its cheapest offers, number of offers and a price history chart.
Prices are checked when you click, or automatically while the app is open in the browser.
Set "alert below" to be notified.

![Favorite searches with price history](docs/favorites.png)

## 4. Stash value

Open a stash tab in the game and press the period key `.` or `Num 1` (with `gfn-scan.bat` running),
or paste a screenshot of the tab with `Ctrl+V`. The app recognises the tab, counts the stacks
and shows the value and the change since last time.

Supported tabs: Currency, Essences, Delirium, Breach, Ritual, Abyss, Expedition, Augments.

![Stash page](docs/stash.png)

> Stack counts are read from a picture and can be wrong. Check a result that looks odd;
> you can delete it from the history.

## 5. Currency rates

Rates from poe.ninja with 7-day charts, your own starred list and alerts above or below a price.

![Currency page](docs/currency.png)

## 6. Build comparer

Paste your Path of Building code and one or more other builds. The app lists differences in gear,
gems and passive tree. This part is still being extended.

![Build comparer](docs/builds.png)

## Is it safe?

Do not take our word for it: all the code is in this repository.

**What it does not do**

- It does not ask for your Path of Exile login, password or session cookie.
- It does not send key presses or mouse clicks to the game, and does not read or change game memory or files.
- It does not upload your screenshots. They are read on your computer.

**What it does, so you know**

- While `gfn-scan.bat` is running, `app/hotkey.ps1` checks whether `Alt+G`, `.`, `Num 1` or `Esc`
  are pressed. It does not record what you type.
- It takes a screenshot on `Alt+G`, `.` or `Num 1`, **also when you are not in the game**
  (for example when you type a dot in a chat). Close the scan window when you do not play.
- The last screenshot of each kind is kept in `app/data` on your computer, to check reading mistakes.
- The web page only answers requests from your own computer.

**Where it connects**

| Address | Why |
|---|---|
| `pathofexile.com` | Official trade search, item and stat lists |
| `poe.ninja`, `web.poecdn.com` | Currency rates and icons |
| `repoe-fork.github.io` | Item bases, possible bonuses, pictures |
| `poe2db.tw` | Unique items (only when you run the import) |
| `raw.githubusercontent.com`, `pobb.in` | Build comparer |

**Antivirus:** a script that watches hotkeys and takes screenshots can look suspicious to some
antivirus programs. Read [app/hotkey.ps1](app/hotkey.ps1), or upload the files to
[VirusTotal](https://www.virustotal.com/) before you run them.

## Requirements

- Windows 10 or 11 with the English OCR language
- [XAMPP](https://www.apachefriends.org/) (PHP 8.2, Apache, MariaDB)
- Path of Exile 2 with the English game client

## Installation

1. Download the ZIP of this repository. Before unpacking: right click → **Properties** → **Unblock**.
2. Put the files in `C:\xampp\htdocs\poe2`.
3. Start **Apache** and **MySQL** in the XAMPP Control Panel.
4. Open <http://localhost/poe2/>.
5. Download the unique database and the pictures (once, and again after game patches):

   ```powershell
   C:\xampp\php\php.exe C:\xampp\htdocs\poe2\app\import_uniques.php
   C:\xampp\php\php.exe C:\xampp\htdocs\poe2\app\import_pictures.php
   ```

6. For the in-game price check and the stash hotkey run `gfn-scan.bat`.

## Disclaimer

Unofficial fan tool. It is not affiliated with or endorsed by Grinding Gear Games or NVIDIA.
Path of Exile 2 and its art belong to Grinding Gear Games. Prices are asking prices and approximate.
