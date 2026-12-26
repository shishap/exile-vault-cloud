<p align="center">
  <img src="logo.svg" alt="Exile Vault Cloud logo" width="128">
</p>

<h1 align="center">Exile Vault Cloud</h1>

<p align="center">
  <b>Made for GeForce NOW players of Path of Exile 2</b><br>
  Market search, stash value and currency tools that run on your own computer.
</p>

<p align="center">
  <img src="promo/exile-vault-cloud-1920x1080.png" alt="Overview of Exile Vault Cloud">
</p>

> **This is a basic version, still being tested.** It is here to be tried out and checked.
> Some parts are only a foundation and better versions will follow.

> **No `.exe` file.** The app is plain PHP, JavaScript, PowerShell and two small `.bat` files.
> You can read every line before you run it, and scan it with any antivirus.
> See [Is it safe?](#is-it-safe)

**Contents:** [Installation](#installation) · [Why](#why) · [Shop](#1-shop-search-like-on-trade) ·
[Favorites](#2-favorites-and-price-alerts) · [Stash](#3-stash-value) · [Currency](#4-currency-rates) ·
[Builds](#5-build-comparer-work-in-progress) · [Item price check](#6-item-price-check-basic-being-tested) ·
[GGG rules](#rules-of-grinding-gear-games) · [Is it safe?](#is-it-safe)

![Dashboard](docs/dashboard.png)

## Installation

The app is a small website that runs **only on your computer**. To run it you need XAMPP,
a free program that provides the web server (Apache) and the database (MySQL).

**You need:** Windows 10 or 11 with the English OCR language, and Path of Exile 2 with the English game client.

### Step 1. Install XAMPP

Download it from [apachefriends.org](https://www.apachefriends.org/) and install it in `C:\xampp`.

### Step 2. Download the app

On this page click the green **Code** button → **Download ZIP**.
Before unpacking, right click the ZIP → **Properties** → tick **Unblock** → **OK**
(otherwise Windows may block the scripts).

### Step 3. Put the files in place

Create the folder `C:\xampp\htdocs\poe2`. Unpack the ZIP, open the folder inside it and copy
**everything from that folder** into `poe2`. The file `index.php` must be directly in `poe2`.

### Step 4. Start the server

Open **XAMPP Control Panel** and click **Start** next to **Apache** and **MySQL**.

### Step 5. Download item data (recommended)

Double click **`download-data.bat`** in `C:\xampp\htdocs\poe2` and wait for "Done".

**What is it for?** Game pictures and the list of unique items are not included in this repository.
This file downloads them to your computer (about 45 MB):

| What | From | Why you want it |
|---|---|---|
| Unique items: bonuses, roll ranges, pictures | [poe2db.tw](https://poe2db.tw/) | Choosing a unique in the Shop shows everything it can have |
| Pictures of ordinary items | [RePoE](https://github.com/repoe-fork/poe2) | The Shop shows pictures at once |

The app also works without it, but slower and with less detail about uniques.
Run it again after a game patch.

### Step 6. Open the app

Go to <http://localhost/poe2/> in your browser.

### Step 7. Hotkeys (optional)

Double click **`gfn-scan.bat`** and keep its window open while you play.
It enables `.` / `Num 1` for the stash and `Alt+G` for the item price check.

**Next time** you only need steps 4 and 6 (and 7 if you want the hotkeys).

## Why

On GeForce NOW the game runs in the cloud, so tools that copy an item from the game do not help.
Exile Vault Cloud reads a picture of your screen instead, with the text recognition built into Windows.

## 1. Shop: search like on trade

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

## 2. Favorites and price alerts

Save a search and see its cheapest offers, number of offers and a price history chart.
Prices are checked **only when you click** "Price" or "Check all prices". The app never asks the trade
site on a timer. Set "alert below" to be told when such a check finds an offer at or below your price.

![Favorite searches with price history](docs/favorites.png)

## 3. Stash value

Open a stash tab in the game and press the period key `.` or `Num 1` (with `gfn-scan.bat` running),
or paste a screenshot of the tab with `Ctrl+V`. The app recognises the tab, counts the stacks
and shows the value and the change since last time.

Supported tabs: Currency, Essences, Delirium, Breach, Ritual, Abyss, Expedition, Augments.

![Stash page](docs/stash.png)

> Stack counts are read from a picture and can be wrong. Check a result that looks odd;
> you can delete it from the history.

## 4. Currency rates

Rates from poe.ninja with 7-day charts, your own starred list and alerts above or below a price.

![Currency page](docs/currency.png)

## 5. Build comparer (work in progress)

**This is only the foundation for now.** Paste your Path of Building code and one or more other builds,
and the app lists differences in gear, gems and passive tree as text.
The plan is a simpler, visual version that is easy to use.

![Build comparer](docs/builds.png)

## 6. Item price check (basic, being tested)

There are better tools for pricing single items. This is a basic version to test the idea,
and a better one will come later.

With `gfn-scan.bat` running, hold `Alt` over an item and press `G`. A small card shows the cheapest
offers. You can tick bonuses, change minimum values, search again and open the search on the
official trade site. `Esc` closes the card.

![Price card above an item](docs/price-check.png)

Without the hotkey use the **Paste item** page: paste a screenshot with `Ctrl+V`, choose a picture,
or share the game window.

![Paste item page](docs/paste.png)

## Rules of Grinding Gear Games

Read this before you use the Shop or the item price check.

- They use the search of the official trade website. It is **not** part of the official API, and GGG's
  [developer documentation](https://www.pathofexile.com/developer/docs) says that reverse engineering such
  addresses is against the [Terms of Use](https://www.pathofexile.com/legal/terms-of-use-and-privacy-policy) (7i).
  GGG may act against accounts that use tools which break their rules. **Use these parts at your own risk.**
- The app sends nothing to the game, takes one screenshot per key press and never asks the trade site on a timer.
- Stash value, currency rates and the build comparer do not search the trade site (prices come from poe.ninja,
  only the list of leagues comes from the trade site).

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
| `poe2db.tw` | Unique items (only when you download item data) |
| `raw.githubusercontent.com`, `pobb.in` | Build comparer |

**Antivirus:** a script that watches hotkeys and takes screenshots can look suspicious to some
antivirus programs. Read [app/hotkey.ps1](app/hotkey.ps1), or upload the files to
[VirusTotal](https://www.virustotal.com/) before you run them.

## Disclaimer

This product isn't affiliated with or endorsed by Grinding Gear Games in any way.
It is an unofficial fan tool, not affiliated with NVIDIA either.
Path of Exile 2 and its art belong to Grinding Gear Games. Prices are asking prices and approximate.
