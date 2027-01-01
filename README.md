# metamint/pdf

Turns a print page's HTML into a PDF, without Chrome, Node or any system library.

```bash
composer require metamint/pdf
```

```php
use MetaMint\Pdf\Engine;
use MetaMint\Pdf\PageSetup;

$pdf = (new Engine)->render($html, new PageSetup(210, 297, margins: [6, 6, 6, 6]));
```

Sizes are in millimetres; margins go top, right, bottom, left. A page whose
CSS has its own `@page` size or margins keeps those.

A long page can be written to a file and handed over open, so PHP never holds
it whole: `$page = tmpfile(); … (new Engine)->render($page, $setup)`. Blocks
right inside `<body>` with a forced page break between them, such as many
vouchers in one PDF, are made one at a time and need little memory.

## What a page may hold

- Styles in `<style>` or `style=""`, pictures as `data:` addresses, drawings as
  `<svg>`. Nothing is fetched, no file is opened and no script runs.
- A picture shown many times may be kept once, as
  `<script type="application/x-picture" id="logo">data:image/png;base64,…</script>`,
  and named by each copy: `<img src="#logo">`.
- Arial, Times and Courier are drawn with fonts of the same widths that are
  built in, so every server prints alike. ₹ and Devanagari, Bengali, Gujarati,
  Gurmukhi, Tamil, Telugu, Kannada, Malayalam and Odia text have fonts too.

## Servers

Linux on ARM (aarch64), and Macs with Apple chips. Servers with Intel or AMD
processors are not supported. PHP needs `proc_open`.

The engine is a program in `bin/`, checked against `bin/SHA256SUMS` before it
is used. If your deploy drops the permission to run it, name a private folder
of your app where a copy may be kept:

```php
$engine = new Engine(copies: '/path/to/app/storage/pdf-engine');
```

## When there is no PDF

`render()` throws a `PdfException`. Its `reason` says why, and
`$exception->reason->isServerProblem()` whether the server has to be put right.

| Reason | Meaning |
|---|---|
| `UnsupportedServer` | No engine for this system or processor |
| `EngineMissing`, `EngineChanged` | Install the package again |
| `ProgramsBlocked` | PHP may not start programs, or not from that folder |
| `TooSlow`, `TooLarge` | The page is over a limit |
| `WrongSetup` | The paper or margins make no sense |
| `UnknownCharacters` | The page uses a digit or a currency sign no built-in font has; the message names it. Any other such character prints as an empty box |
| `TextCheckFailed` | Some text would be missing or printed twice |

## Terms

Proprietary: the package can be downloaded, but no right to use it is given.
The work of others inside it is listed in `THIRD-PARTY.txt`.
