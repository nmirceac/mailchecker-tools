# Icons

One call returns the permanent, public URL of an image file: an icon from the library (or your own SVG),
recoloured, alone or on a circle, square or rounded square, as a png, svg, jpeg or webp. It is made for places
that can't use SVG or icon fonts, such as emails and PDFs, and works just as well on a site.

```php
use MailcheckerTools\Facades\Mailcheck;

$url = Mailcheck::iconUrl('facebook', ['shape' => 'circle', 'shape_color' => '#1877f2', 'size' => 48]);
// https://icons.weanswer.it/icons/52/facebook-52748e08befbde80b0cb2adcf4072b00.png
```

![facebook](https://icons.weanswer.it/icons/52/facebook-52748e08befbde80b0cb2adcf4072b00.png) ![instagram](https://icons.weanswer.it/icons/7a/instagram-7af9924057e555e89e3008c7ce6f8a87.png) ![linkedin](https://icons.weanswer.it/icons/21/linkedin-218b8598c8e62b37a1603aa6a183f77f.png) ![x](https://icons.weanswer.it/icons/cf/x-cff488b87e41d320c7cb84ef3c4a2dff.png) ![youtube](https://icons.weanswer.it/icons/65/youtube-65c9ad746a150ed5fb4a6fdb5446bf09.png) ![tiktok](https://icons.weanswer.it/icons/85/tiktok-85d2613d34a1b65714d6eb15b2e42e0b.png) ![wa](https://icons.weanswer.it/icons/18/wa-1898c22edc0825caa773a7b0f9c2c28a.png) ![pinterest](https://icons.weanswer.it/icons/27/pinterest-27f222c24c759bd7fef2029f189a1e9f.png)

**Every image on this page is served by `icons.weanswer.it` and was made by the call written next to it.**
The same icon and parameters always give the same URL, and it never stops working: put it in emails and
cache it for good.

* [Gallery](#gallery): [colour and size](#colour-and-size), [shapes](#shapes), [borders and outlines](#borders-and-outlines),
  [padding and trim](#padding-and-trim), [background](#background), [formats](#formats),
  [Material Design Icons](#material-design-icons)
* [Parameters](#parameters)
* [The answer and its URL](#the-answer-and-its-url)
* [Finding icons](#finding-icons)
* [Your own icons](#your-own-icons)
* [Errors and limits](#errors-and-limits)
* [Command line](#command-line)

Token abilities: `icons:render` to draw and list (every token has it), `icons:manage` to upload your own
(ticked per token in the portal).

## Gallery

Each row is `Mailcheck::iconUrl('<icon>', <options>)`. Images are shown at the size they were drawn (`size`,
64 px unless given). Some examples are black on a transparent background, so they disappear on a dark page.

### Colour and size

A glyph has one colour: `colors` takes it as the first item. Without a shape the default is black.

| Icon | Options | Result |
|---|---|---|
| `facebook` | `[]` | ![facebook](https://icons.weanswer.it/icons/4f/facebook-4fe5316fb69da4d8ee185949c422e93c.png) |
| `facebook` | `['colors' => ['#1877f2']]` | ![facebook](https://icons.weanswer.it/icons/bc/facebook-bc5c803047d2bd69b0f42b0c0126bf0d.png) |
| `mdiHeart` | `['colors' => ['#e11d48'], 'size' => 16]` | ![mdiHeart](https://icons.weanswer.it/icons/6a/mdiHeart-6a648605c5f6865ae873f42abefbf8b0.png) |
| `mdiHeart` | `['colors' => ['#e11d48'], 'size' => 24]` | ![mdiHeart](https://icons.weanswer.it/icons/5d/mdiHeart-5de40f6e6bb7b3baeb75caf5d7260f0c.png) |
| `mdiHeart` | `['colors' => ['#e11d48'], 'size' => 32]` | ![mdiHeart](https://icons.weanswer.it/icons/98/mdiHeart-984fa50f44d59d5fe95e5be4e6634c30.png) |
| `mdiHeart` | `['colors' => ['#e11d48'], 'size' => 64]` | ![mdiHeart](https://icons.weanswer.it/icons/42/mdiHeart-4290ee944f806afa396cb7f7177cb84f.png) |
| `mdiHeart` | `['colors' => ['#e11d48'], 'size' => 128]` | ![mdiHeart](https://icons.weanswer.it/icons/b9/mdiHeart-b92f38a41b1a50ed4b2575a1af59c253.png) |

`size` is the width in pixels, 8 to 1024. For sharp icons on retina screens, draw twice the size you show:
`'size' => 40` in `<img src="…" width="20" height="20">`.

### Shapes

On a shape the glyph is **white** unless you give `colors`; the shape is black unless you give `shape_color`.

| Icon | Options | Result |
|---|---|---|
| `mdiEmailOutline` | `['shape' => 'circle', 'shape_color' => '#2563eb']` | ![mdiEmailOutline](https://icons.weanswer.it/icons/6b/mdiEmailOutline-6b132167a2a43ddc0b8d4d3dac65946c.png) |
| `mdiEmailOutline` | `['shape' => 'square', 'shape_color' => '#2563eb']` | ![mdiEmailOutline](https://icons.weanswer.it/icons/e1/mdiEmailOutline-e137dfb37abcbc41c59a73c210bc8698.png) |
| `mdiEmailOutline` | `['shape' => 'rounded', 'shape_color' => '#2563eb']` | ![mdiEmailOutline](https://icons.weanswer.it/icons/74/mdiEmailOutline-74945d8557d7bbf897dfffd54696a982.png) |
| `mdiEmailOutline` | `['shape' => 'rounded', 'radius' => 10, 'shape_color' => '#2563eb']` | ![mdiEmailOutline](https://icons.weanswer.it/icons/96/mdiEmailOutline-96491ebfa388331f5a4b3f4fae5e716e.png) |
| `mdiEmailOutline` | `['shape' => 'rounded', 'radius' => 35, 'shape_color' => '#2563eb']` | ![mdiEmailOutline](https://icons.weanswer.it/icons/8a/mdiEmailOutline-8a027a4982a93625ebf6055955b0695b.png) |
| `mdiEmailOutline` | `['shape' => 'rounded', 'radius' => 50, 'shape_color' => '#2563eb']` | ![mdiEmailOutline](https://icons.weanswer.it/icons/3c/mdiEmailOutline-3ca4b9e08aed9309d42a3fb525051b3c.png) |
| `mdiEmailOutline` | `['shape' => 'circle', 'shape_color' => '#dbeafe', 'colors' => ['#2563eb']]` | ![mdiEmailOutline](https://icons.weanswer.it/icons/43/mdiEmailOutline-4379209e2b2d991f1d17368ce8f5dff3.png) |

`radius` is a percentage of the size (0 to 50, default 20): 50 is a circle.

Everything combines. The same heart with a shape and its colour, then its own colour, as an outline, bigger on
a dark tile, and with a border, a gap and a larger size:

| Icon | Options | Result |
|---|---|---|
| `mdiHeart` | `['shape' => 'circle', 'shape_color' => '#e11d48']` | ![mdiHeart](https://icons.weanswer.it/icons/af/mdiHeart-aff7ee0498799f17a57b7514c45f106a.png) |
| `mdiHeart` | `['shape' => 'rounded', 'shape_color' => '#ffe4e6', 'colors' => ['#e11d48']]` | ![mdiHeart](https://icons.weanswer.it/icons/5b/mdiHeart-5b94f1b0e5d19c8e8bda899fa3f28e32.png) |
| `mdiHeart` | `['shape' => 'circle', 'shape_color' => 'transparent', 'border_width' => 5, 'border_color' => '#e11d48', 'colors' => ['#e11d48']]` | ![mdiHeart](https://icons.weanswer.it/icons/2e/mdiHeart-2e18ae697d43903df0c06c0ad65a8b0e.png) |
| `mdiHeart` | `['shape' => 'rounded', 'radius' => 30, 'shape_color' => '#111827', 'colors' => ['#fb7185'], 'padding' => -8]` | ![mdiHeart](https://icons.weanswer.it/icons/b8/mdiHeart-b8ac8b26f3d95388409effc2e692fbd9.png) |
| `mdiHeart` | `['shape' => 'square', 'shape_color' => '#e11d48', 'colors' => ['#ffe4e6'], 'border_width' => 6, 'border_color' => '#9f1239', 'border_gap' => 4, 'size' => 96]` | ![mdiHeart](https://icons.weanswer.it/icons/fb/mdiHeart-fb60a86d4ea8b02bda9a040307c2cee9.png) |

### Borders and outlines

A border is a ring along the shape's edge, so it needs a shape. `border_gap` leaves space between the ring and
the fill. For an outline, make the shape `transparent` and give the glyph a colour (it would be white).

| Icon | Options | Result |
|---|---|---|
| `mdiPhone` | `['shape' => 'circle', 'shape_color' => 'transparent', 'border_width' => 4, 'border_color' => '#0f766e', 'colors' => ['#0f766e']]` | ![mdiPhone](https://icons.weanswer.it/icons/e9/mdiPhone-e9630b3a654f75aa023fa6ba877ce2ef.png) |
| `mdiPhone` | `['shape' => 'circle', 'shape_color' => '#0f766e', 'border_width' => 4, 'border_color' => '#f59e0b']` | ![mdiPhone](https://icons.weanswer.it/icons/5e/mdiPhone-5e171020b25ed94e9d74d5b912a58a81.png) |
| `mdiPhone` | `['shape' => 'circle', 'shape_color' => '#0f766e', 'border_width' => 4, 'border_color' => '#0f766e', 'border_gap' => 4]` | ![mdiPhone](https://icons.weanswer.it/icons/9f/mdiPhone-9f4f4f61a45e3b4d9468786bdc4286e6.png) |
| `mdiPhone` | `['shape' => 'rounded', 'radius' => 25, 'shape_color' => '#fef3c7', 'border_width' => 5, 'border_color' => '#f59e0b', 'colors' => ['#b45309']]` | ![mdiPhone](https://icons.weanswer.it/icons/22/mdiPhone-225c67d361a5c15053817191e8672b9e.png) |

### Padding and trim

Library glyphs carry their own margin. `padding` adds space around the glyph (up to 40) or, when negative (down
to -20), makes it bigger. `trim` fits the drawing's own bounds instead of that margin.

| Icon | Options | Result |
|---|---|---|
| `mdiStar` | `['shape' => 'circle', 'shape_color' => '#7c3aed', 'padding' => -10]` | ![mdiStar](https://icons.weanswer.it/icons/13/mdiStar-1341ed4adecfef25842e5463fec0720c.png) |
| `mdiStar` | `['shape' => 'circle', 'shape_color' => '#7c3aed']` | ![mdiStar](https://icons.weanswer.it/icons/3f/mdiStar-3f58965783351c1300d4506409b3abf3.png) |
| `mdiStar` | `['shape' => 'circle', 'shape_color' => '#7c3aed', 'padding' => 10]` | ![mdiStar](https://icons.weanswer.it/icons/f0/mdiStar-f088140728f8701152e275966dc4b3b7.png) |
| `mdiStar` | `['shape' => 'circle', 'shape_color' => '#7c3aed', 'padding' => 25]` | ![mdiStar](https://icons.weanswer.it/icons/28/mdiStar-2826084ce82dbcb11cac8746371f25a2.png) |
| `mdiStar` | `['colors' => ['#7c3aed'], 'background' => '#ede9fe']` | ![mdiStar](https://icons.weanswer.it/icons/06/mdiStar-06f53155068f9c227b55f91625e7ff0a.png) |
| `mdiStar` | `['colors' => ['#7c3aed'], 'background' => '#ede9fe', 'trim' => true]` | ![mdiStar](https://icons.weanswer.it/icons/38/mdiStar-385f52dacb75262a6be178fda08e573a.png) |

### Background

`background` fills the whole square, the corners around a circle included. A JPEG has no transparency: it is
white unless `background` is set.

| Icon | Options | Result |
|---|---|---|
| `mdiBell` | `['shape' => 'circle', 'shape_color' => '#dc2626', 'background' => '#fee2e2']` | ![mdiBell](https://icons.weanswer.it/icons/a6/mdiBell-a69a38db7d0451b3a7adaf37e0f7dce7.png) |
| `mdiBell` | `['format' => 'jpeg', 'shape' => 'circle', 'shape_color' => '#dc2626']` | ![mdiBell](https://icons.weanswer.it/icons/14/mdiBell-1415006a71804672c7e49a748f16d6b0.jpg) |
| `mdiBell` | `['format' => 'jpeg', 'shape' => 'circle', 'shape_color' => '#dc2626', 'background' => '#111827']` | ![mdiBell](https://icons.weanswer.it/icons/e2/mdiBell-e2cfdcee9ec066e28bb6eaecf73ae4b5.jpg) |

### Formats

The same icon in each format. `quality` (50 to 100, default 90) applies to jpeg and webp; webp at 100 is
lossless.

| Icon | Options | Result | File |
|---|---|---|---|
| `mdiMapMarker` | `['shape' => 'circle', 'shape_color' => '#ea580c']` | ![mdiMapMarker](https://icons.weanswer.it/icons/fd/mdiMapMarker-fdbe50eb2373139a49d3448a02b721a5.png) | png, 945 bytes |
| `mdiMapMarker` | `['format' => 'svg', 'shape' => 'circle', 'shape_color' => '#ea580c']` | ![mdiMapMarker](https://icons.weanswer.it/icons/dd/mdiMapMarker-ddaee4fcb6bc85beb203955cab038d28.svg) | svg, 500 bytes |
| `mdiMapMarker` | `['format' => 'jpeg', 'shape' => 'circle', 'shape_color' => '#ea580c']` | ![mdiMapMarker](https://icons.weanswer.it/icons/af/mdiMapMarker-afd6304f6b274f3f229cf9aead833167.jpg) | jpeg (`.jpg`), 3,294 bytes |
| `mdiMapMarker` | `['format' => 'webp', 'shape' => 'circle', 'shape_color' => '#ea580c']` | ![mdiMapMarker](https://icons.weanswer.it/icons/cc/mdiMapMarker-cc04959684cd49236d85caabe5a6443b.webp) | webp, 1,460 bytes |

Use png for emails (every client shows it), svg where the page can scale it.

### Material Design Icons

About 7,450 icons named `mdi…` (`mdiAccount`, `mdiEmailOutline`, …), all drawn the same way:

![mdiEmailOutline](https://icons.weanswer.it/icons/9e/mdiEmailOutline-9eb605f2e63e351b7b4fd610ee2d4d02.png) ![mdiPhone](https://icons.weanswer.it/icons/34/mdiPhone-34019e1acbe0a499348c051fa56205f8.png) ![mdiMapMarker](https://icons.weanswer.it/icons/db/mdiMapMarker-db23681954bd2f3e330c136e7c34e8ef.png) ![mdiCalendar](https://icons.weanswer.it/icons/68/mdiCalendar-68f2ddd6046d956b316b841ff347a4c7.png) ![mdiCheckCircle](https://icons.weanswer.it/icons/dc/mdiCheckCircle-dc01b439cd5669e08dc6c0b483d21a35.png) ![mdiCartOutline](https://icons.weanswer.it/icons/9a/mdiCartOutline-9a3f848e6b070b50f8a545d27dfd71eb.png) ![mdiLock](https://icons.weanswer.it/icons/df/mdiLock-df8d55a55af5064b7209ef53497b1533.png) ![mdiBell](https://icons.weanswer.it/icons/8f/mdiBell-8fc23344e2f9d3404e6e49e0b6f6ad39.png)

```php
foreach (['mdiEmailOutline', 'mdiPhone', 'mdiMapMarker', 'mdiCalendar', 'mdiCheckCircle', 'mdiCartOutline', 'mdiLock', 'mdiBell'] as $icon) {
    $urls[$icon] = Mailcheck::iconUrl($icon, ['shape' => 'rounded', 'shape_color' => '#1e293b', 'size' => 48]);
}
```

## Parameters

All optional. Sizes and distances are percentages of the icon's size.

| Parameter | Values | Default |
|---|---|---|
| `format` | `png`, `svg`, `jpeg`, `webp` | `png` |
| `size` | width in pixels, 8 to 1024 | 64 |
| `colors` | one per colour slot, e.g. `['#ffffff']` (a glyph has one) | the icon's own (black); white on a shape |
| `shape` | `none`, `circle`, `square`, `rounded`, `squircle`, `hexagon` | `none` |
| `shape_color` | a colour, or `transparent` | `#000000` |
| `shape_color_2` | a second colour: the shape fades into it | none |
| `gradient_angle` | the fade's direction in degrees: 0 left to right, 90 top to bottom | 90 |
| `shadow` | `soft`: a soft shadow under the shape (it moves in a little to make room) | none |
| `radius` | corners of `rounded`, 0 to 50 | 20 |
| `padding` | space around the glyph, -20 to 40 (negative: bigger) | 0 (the glyph's own margin) |
| `border_width` | a ring along the shape's edge, 0 to 20 | 0 (none) |
| `border_color` | a colour | `#000000` |
| `border_gap` | space between the ring and the fill, 0 to 10 | 0 |
| `background` | a colour, or `transparent`: fills the whole square | transparent; white for a JPEG |
| `trim` | fit the drawing's own bounds instead of its margin | false |
| `quality` | jpeg and webp, 50 to 100 (webp 100: lossless) | 90 |

Rules worth knowing:

* **Colours** are `#rrggbb` or `#rgb`, with or without the `#`, in any case. There is no alpha and there are
  no colour names; `transparent` is accepted for `shape_color` and `background` only.
* **A glyph on a shape is white** unless `colors` is given, so an outline (`shape_color` `transparent` and a
  border) needs a glyph colour.
* **Borders need a shape:** with `shape` `none`, the border parameters are left out.
* **A JPEG is never transparent:** its background is white unless you set one.
* **Artwork** (a wide drawing, such as a logo you upload) is drawn as it is, `size` wide in its own
  proportions. It takes `format`, `size`, `colors` (one per colour slot), `background`, `trim` and `quality`;
  shapes, padding and borders don't apply.
* Parameters that don't apply, default values given explicitly and other spellings of a colour (`1877F2`,
  `#1877f2`) don't make a new file: the URL is the same.

## Tabler and Lucide

Besides nuz2's set and the Material Design Icons, the library has **Tabler Icons** (`tabler-*` outline and
`tabler-*-filled`, about 7,000, MIT) and **Lucide** (`lucide-*`, about 2,200, ISC): line icons for interfaces, drawn
in one colour like any glyph and with a margin that sits well on a shape. Find them with
`Mailcheck::icons(['collection' => 'tabler', 'search' => 'calendar'])`.

```php
Mailcheck::iconUrl('tabler-calendar-check', ['shape' => 'squircle', 'shape_color' => '#0f766e', 'size' => 48]);
Mailcheck::iconUrl('lucide-mail', ['colors' => ['#7e22ce'], 'size' => 24]);
```

## Avatars, badges and QR codes

Drawn the same way and served from the same permanent URLs (token ability `icons:render`):

```php
Mailcheck::avatar('Ana-Maria Popescu');                                 // "AP" on a colour picked from the name
Mailcheck::avatar('ana.popescu@example.com', ['shape' => 'squircle', 'size' => 96, 'shadow' => 'soft']);
Mailcheck::avatar('x', ['initials' => 'WA', 'background' => '#1d4ed8']);

Mailcheck::badge('Verified', options: ['icon' => 'tabler-check', 'height' => 24, 'scale' => 2]);
Mailcheck::badge('build', 'passing', ['value_color' => '#16a34a', 'shape' => 'pill']);

Mailcheck::qrCode('https://example.com/offer');                         // a QR code of the link
Mailcheck::qrCode('https://example.com/offer', ['short_link' => true]); // of an rw2.ro link to it: scans are counted
Mailcheck::qrCode(['type' => 'wifi', 'ssid' => 'Office', 'password' => 'secret'], ['logo' => 'tabler-wifi']);
Mailcheck::qrCode(['type' => 'vcard', 'name' => 'Ana Popescu', 'phone' => '+40 721 000 000', 'email' => 'ana@example.com']);
```

Each returns `url`, `format`, `width`, `height`, `bytes`, `hash` and `cached` (`initials` for an avatar, `short_url`
for a QR code's short link), and is cached like icons.

* **Avatars:** `name` or `initials` (1 to 3); `shape` `circle` (default), `square`, `rounded`, `squircle`,
  `hexagon`; `background` (by default one of 16 colours picked from the name: the same name, the same colour),
  `background_2` and `gradient_angle`, `shadow`, `color` (white or near-black by contrast), `weight` `semibold` or
  `medium`, `size`, `format`. Drawn on the Mail Checker from the name only; only the initials are kept with the file.
* **Badges:** `label`, optional `value`, optional `icon` (a library glyph), `height` 14 to 128 px (the width follows
  the text), `scale` 1 to 4, `shape` `rounded`, `square`, `pill`, `label_color`, `value_color`, `label_text_color`,
  `value_text_color`, `weight`, `format`. Show a `scale: 2` image at half its pixel size.
* **QR codes:** `type` `url`, `text`, `email` (`email`, `subject`, `body`), `phone`, `sms` (`phone`, `message`),
  `wifi` (`ssid`, `password`, `encryption`, `hidden`), `vcard` (`name`, `organisation`, `title`, `phone`, `email`,
  `website`, `address`, `note`), `geo` (`latitude`, `longitude`); `size` (256), `dark` on `light` (at least 3:1 apart,
  else a 422; `light: transparent`), `margin` (4 modules), `error_correction` `L`, `M`, `Q`, `H`, `logo` (an icon in
  the middle; correction becomes H). The files are public like icons: don't put in a QR code what you wouldn't put
  in an email.
* Text is drawn as outlines (Inter), so an SVG looks the same everywhere, without fonts.

## The answer and its URL

`Mailcheck::iconUrl()` returns the URL. `Mailcheck::icon()` returns the whole answer:

```php
$icon = Mailcheck::icon('mdiMapMarker', ['format' => 'svg', 'shape' => 'circle', 'shape_color' => '#ea580c']);

$icon['url'];      // https://icons.weanswer.it/icons/dd/mdiMapMarker-ddaee4fcb6bc85beb203955cab038d28.svg
$icon['format'];   // "svg"
$icon['width'];    // 64
$icon['height'];   // 64 (artwork: in the drawing's proportions)
$icon['bytes'];    // 500
$icon['hash'];     // the 32 characters in the file name
$icon['cached'];   // true: the Mail Checker had made it before (the same URL)
```

* The URL is `https://icons.weanswer.it/icons/<first two characters of the hash>/<icon>-<hash>.<png|svg|jpg|webp>`.
  The hash covers the icon, its drawing and the parameters, so a URL always shows the same picture: if an
  icon's drawing is replaced later, new calls get a new URL and the old one keeps the old drawing.
* The files are public (no token) and either Mail Checker worker serves them.
* URLs are also kept in your default cache for 30 days (`MAILCHECKER_ICONS_CACHE_MINUTES`, 0 = off), so an icon
  is asked for once; the order of the options doesn't matter. Storing the URL yourself (a column, a config
  value, the email template) is fine too, and the package can do it for you: see the next section.

## A table of your icons

Instead of the cache, the package can keep the icons you asked for in a table of your own. An icon and its
parameters are then asked of the Mail Checker once and found in your database for good, and the table shows
which icons your app uses and how often.

```bash
php artisan vendor:publish --tag=mailchecker-tools-migrations   # also the checks and links tables: delete what you don't want
php artisan migrate
```

```dotenv
MAILCHECKER_ICONS_STORE=true
```

Nothing else changes: `Mailcheck::iconUrl()` and `icon()` look in the table first.

```php
use MailcheckerTools\Models\GeneratedIcon;

GeneratedIcon::query()->orderByDesc('uses')->limit(10)->get(['icon', 'params', 'url', 'uses', 'last_used_at']);   // the icons used most
GeneratedIcon::query()->where('icon', 'facebook')->get();                                                         // every variant of one icon
GeneratedIcon::query()->where('last_used_at', '<', now()->subYear())->count();                                    // no longer used
```

| Column | |
|---|---|
| `icon`, `params` | the slug and the parameters as you asked for them (JSON) |
| `url`, `format`, `width`, `height`, `bytes`, `hash` | the answer |
| `uses`, `last_used_at` | how often your app took this URL, and when last |
| `request_key` | the icon and its parameters as one key (the order of the parameters doesn't matter) |

* **Uses are counted without a write per call.** They are added up while a request, a queued job or a command
  runs and written when it ends: one `UPDATE` per icon, however many recipients a mail had.
  `MAILCHECKER_ICONS_COUNT_USES=false` switches the counting off.
* A row is per icon **and parameters as written**: `'#1877F2'` and `'#1877f2'` are two rows with the same URL.
* `uploadIcon()` and `deleteIcon()` remove that icon's rows, since a new drawing has new URLs. A drawing
  replaced by someone else (another app with the same token, the portal) is not noticed: delete its rows.
* The cache is not used while the table is on. If the table can't be read or written (not migrated yet), the
  Mail Checker is asked as if it were off, and a warning is logged.
* `MAILCHECKER_ICONS_TABLE` and `MAILCHECKER_ICONS_CONNECTION` name the table and its connection (set them
  before migrating).

## Finding icons

```php
$page = Mailcheck::icons(['search' => 'email', 'per_page' => 20]);

$page['total'];   // how many match
$page['data'];    // [['slug' => 'mdiEmailOutline', 'name' => 'Email outline', 'kind' => 'glyph', 'collection' => 'mdi',
                  //   'brand' => false, 'slots' => 1, 'default_colors' => ['#000000'], 'aspect' => 1.0,
                  //   'tags' => '…', 'own' => false], …]
```

| Filter | |
|---|---|
| `search` | words that must all be in the slug, name or tags |
| `collection` | `social` (logos and contact icons), `custom` (a few more of WeAnswer's), `mdi` (Material Design Icons), `uploaded` (yours) |
| `kind` | `glyph` (one colour, takes shapes) or `artwork` |
| `brand` | `true`: logos of companies and products only |
| `own` | `true`: only the ones your application uploaded |
| `page`, `per_page` | 100 a page by default, at most 500 |

`slots` is how many colours the icon takes, `default_colors` what they are when you give none, and `aspect`
its width divided by its height. Your own icons come first, then the rest by slug.

**The collection `social`** has what an email footer or a contact block needs, 17 icons:

* logos: `facebook`, `fb-alt`, `instagram`, `linkedin`, `li-alt`, `x`, `twitter`, `tw-alt`, `youtube`, `yt-alt`,
  `tiktok`, `pinterest`, `wa` (WhatsApp);
* contact: `mail`, `website`, `web-alt`, `link`.

```php
$social = Mailcheck::icons(['collection' => 'social'])['data'];
```

**The collection `custom`** has `coins`, `debt`, `forward`, `gross-assets`, `policies-benefits` and `headersep`
(a thin header line: the library's one artwork). Everything else is a Material Design Icon (`mdi`).

## Your own icons

With the token ability `icons:manage`:

```php
$answer = Mailcheck::uploadIcon('our-logo', $svg, ['name' => 'Our logo', 'tags' => 'brand logo']);

$answer['created'];    // false: it replaced the icon that had this slug
$answer['warnings'];   // what was left out of the SVG, e.g. ['script']
$answer['data'];       // the icon, as in Mailcheck::icons()

$url = Mailcheck::iconUrl('our-logo', ['size' => 200]);

Mailcheck::deleteIcon('our-logo');   // its URLs keep working
```

* The slug is lower-case letters, digits and hyphens (at most 63 characters, not starting with a hyphen). Your
  icons go before the shared ones of the same slug, and only your application can draw them.
* **Colours that can change** are written `#000000` (the first slot), `#000001` (the second), … in the SVG.
  Or pass `'mono' => true` to make every colour the first slot.
* `'strip_background' => true` takes off a background shape drawn first in `#000000` (an icon exported on
  its own circle).
* `'kind'` is `glyph` or `artwork`. Left out, a roughly square drawing is a glyph and anything else artwork.
* Scripts, images, text, filters and links to other documents are left out of the SVG; `warnings` lists them.
* Replacing an icon doesn't change URLs already made: they keep their drawing.
* Limits: 200 KB per SVG, 500 icons per application.

## Errors and limits

| Status | When |
|---|---|
| 422 | an unknown icon, a bad parameter, an SVG that can't be used, the 501st icon |
| 403 | the token doesn't have `icons:render` (or `icons:manage` for uploads) |
| 404 | `deleteIcon()` of a slug your application doesn't have |
| 429 | over the application's per-minute limit (retried by the client) |
| 503 | no worker can draw icons right now; `isRetryable()` is true |

All throw `MailcheckerTools\Client\MailcheckApiException` (`status`, `errors`). Calls count towards the
application's per-minute limit; a URL answered from your cache or your icons table makes no call, and fetching
the image files is not limited.

## Command line

```bash
php artisan mailchecker:icon facebook --shape=circle --shape-color=1877f2 --size=48
```

```
  URL ........ https://icons.weanswer.it/icons/52/facebook-52748e08befbde80b0cb2adcf4072b00.png
  File ....... png, 48 × 48, 557 bytes
  Made ....... before (the same URL as then)
```

Options: `--format=`, `--size=`, `--color=` (once per colour slot), `--shape=`, `--shape-color=`, `--radius=`,
`--padding=`, `--border-width=`, `--border-color=`, `--border-gap=`, `--background=`, `--trim`, `--quality=`.

## In your tests

`Mailcheck::fake()` answers icon calls without HTTP: see [Testing](testing.md#icons).
