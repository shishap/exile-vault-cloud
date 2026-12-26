<p align="center">
  <img src="logo.svg" alt="Exile Vault Cloud logo" width="128">
</p>

<h1 align="center">Exile Vault Cloud</h1>

<p align="center">
  <b>Made for GeForce NOW players of Path of Exile 2</b><br>
  Price check, stash value and market tools that run on your own computer.
</p>

<p align="center">
  <img src="promo/exile-vault-cloud-1920x1080.png" alt="Screenshots of Exile Vault Cloud">
</p>

## Features

- **In-game price check**: press `Alt+G` over an item and see its price in a small card.
- **Stash value**: a screenshot of a stash tab becomes a list with totals and history.
- **Shop**: trade-like search with favorites, price history and alerts.
- **Uniques**: picture and bonuses of a unique, filled into the search.
- **Currency**: rates, 7-day charts and alerts.

Nothing is sent to the game. The app only takes a screenshot when you press a key.

## Requirements

- Windows 10 or 11 with the English OCR language
- [XAMPP](https://www.apachefriends.org/) (PHP 8.2, Apache, MariaDB)
- Path of Exile 2 with the English game client

## Installation

1. Put the files in `C:\xampp\htdocs\poe2`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Open <http://localhost/poe2/>.
4. Download the unique database and the pictures (once, and again after game patches):

   ```powershell
   C:\xampp\php\php.exe C:\xampp\htdocs\poe2\app\import_uniques.php
   C:\xampp\php\php.exe C:\xampp\htdocs\poe2\app\import_pictures.php
   ```

5. For the in-game price check run `gfn-scan.bat`.

## Data and privacy

Favorites, history and screenshots stay on your computer. The app talks to the official
Path of Exile trade site and poe.ninja for prices. Item data and pictures come from
[poe2db](https://poe2db.tw/) and [RePoE](https://github.com/repoe-fork/poe2).

## Disclaimer

Unofficial fan tool. It is not affiliated with or endorsed by Grinding Gear Games or NVIDIA.
Path of Exile 2 and its art belong to Grinding Gear Games. Prices are approximate.
