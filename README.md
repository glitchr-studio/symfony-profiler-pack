# Symfony Profiler Pack

A floating web debug toolbar for Symfony's profiler: move it out of the way, make it narrower, fold
it. With it, a locale panel, an Omnisense panel (the omni packages installed and those available),
the origin of each Doctrine query and profiler pages that use the whole window.

It is a bundle, with code. Despite its name it is not a Composer "pack" (a package that only requires
others), and it is not the official [`symfony/profiler-pack`](https://github.com/symfony/profiler-pack),
which installs the profiler itself. This one adds to it.

![The toolbar floats over the bottom of the page; a block's details open above it](docs/images/toolbar.png)

## What it adds

- **A toolbar that floats.** A rounded bar over the page, in place of the strip across its bottom.
- **Move it.** Hold the handle at its right end and drag, with the mouse or a finger. Dragged into
  the upper half of the window, it opens its details downwards. On a touch screen the handle is the
  size of a fingertip.
- **Resize it.** Pull its left edge (the cursor says where it starts). Double-click that edge to fold it to its first block, again to
  unfold.
- **Send it aside.** Double-click the handle (double-tap it on a phone): the toolbar slides off to
  the left, its handle staying in view; do it again to bring it back.
- **It keeps to itself.** A press, a drag or a click on the toolbar never reaches the page's own
  listeners: a splash that ends at the first press goes on, a panel that closes on a click elsewhere
  stays open.
- **It remembers.** Place and width are kept by the browser, from one page to the next.
- **It stays in the window.** Wherever it is dragged, kept or restored (a place kept on a wide screen,
  read on a phone), its handle and its right end stay in view, inside what the browser shows of the
  page, and, in its corner, above a bar the page keeps fixed along the bottom of the window (a tab
  bar, a player).
- **It covers no button of the page's panels.** A cookie question floating at the bottom, a dialog, a
  chat button: the toolbar is shown just above it (or at the nearest height clear of it) while it is
  open, and goes back once it is closed. A page can mark anything else with `data-toolbar-avoid`.
  That is decided when a panel comes or goes, never on a scroll, and never while the pointer is over
  the toolbar.
- **The page's own content never moves it.** Scrolling, the end of the page, a footer's links under
  it: the toolbar stays where it is. Open along the bottom of the window, it gives the page room
  instead (`--profiler-pack-room`, as padding below the document's end), so the footer's last line
  scrolls up above it.
- **Where you put it, it stays.** Making way for the page is for the places the pack chooses, its
  corner and aside. Dragged and let go, the toolbar stays exactly there, the window alone bounding
  it: no header, bar, panel or footer of the page moves it. A double click hands it back.
- **On a phone, one piece.** Below 768px, or under a finger, the handle is the right end of the pill
  rather than a box beside it; the pill spans the window, its blocks scroll sideways, and it keeps
  clear of the bottom a phone keeps for itself (`env(safe-area-inset-bottom)`). Closed, the handle
  alone is left, in the corner.
- **A locale block.** The locale of the request, the default one, the timezone, and a link to the
  same page in each other enabled locale when its route has a `{_locale}`.
- **An Omnisense block.** The successor of omnibase's "Base" panel. The application's Composer
  package and the installed packages of the families named (`glitchr/*` and the `omni*/*` families
  by default), each with its version and the commit Composer installed; for a package that is a git
  checkout (a path repository, a clone in `vendor/`), the branch and commit checked out now, flagged
  when it is not the one installed. In the profiler, a second tab lists the packages of those
  families the application could install, from Packagist: latest stable version, description, and
  the `composer require` line to copy; an installed package with a newer stable release is marked
  "update available".
- **The origin of each Doctrine query.** In DoctrineBundle's panel, under each query, the line of the
  application that asked for it (the first frame of its backtrace outside `vendor/`, `var/` and
  `public/`), and below the list, the lines that asked for queries, the busiest first: an N+1 shows
  as one line with many queries. The backtraces are DoctrineBundle's own
  (`profiling_collect_backtrace`), turned on for every connection that does not set it.
- **Wider profiler pages.** The profiler uses the window's whole width.
- **Two fixes.** No unstyled "Loading the web debug toolbar…" while the toolbar loads, and no script
  error from a toolbar block that has no details.

A plain click on the handle still opens and closes the toolbar, as it always did.

![Moved to the top and made narrower: details open downwards](docs/images/moved.png)

![The locale block: the same page in the other locales](docs/images/locale.png)

![On a phone: one piece, above the page's own bar along the bottom](docs/images/phone.png)

## Install

```bash
composer require --dev glitchr/symfony-profiler-pack
```

Enable it where the profiler is, in `config/bundles.php`:

```php
return [
    // ...
    Symfony\Bundle\WebProfilerBundle\WebProfilerBundle::class => ['dev' => true, 'test' => true],
    Glitchr\ProfilerPack\ProfilerPackBundle::class => ['dev' => true],
];
```

Symfony Flex adds the line by itself, for `dev` and `test` as for any `--dev` bundle; `dev` is enough.
There is nothing to configure.

Requires PHP 8.2, Symfony 7.4 or 8 (the CI runs 7.4 and 8.1), and a browser that knows the CSS `:has()` selector (Chrome 105,
Safari 15.4, Firefox 121).

## Configuration

Everything is on by default. Each part has its switch, in `config/packages/profiler_pack.yaml`:

```yaml
when@dev:
    profiler_pack:
        floating: true          # the floating bar; false keeps Symfony's strip
        draggable: true         # moved by its handle
        resizable: true         # resized by its left edge
        minimizable: true       # the two double clicks
        fixes: true             # the loading flash and the script error
        hide_when: ~            # a CSS selector: while <html> or <body> matches it, the toolbar is hidden
        profiler_pages: true    # the profiler's pages on the whole width
        locale_panel: true      # the locale block and its profiler panel
        omnisense_panel: true   # the Omnisense block and its profiler panel
        packages: ['glitchr/*', 'omni*/*', '!omnipay/*']   # the packages it lists; "!" leaves out
        catalogue: true         # the panel asks Packagist what could be installed; false: no network
        catalogue_vendors: [glitchr, omniauth, …]           # the vendors asked, besides those installed
        query_origin: true      # the origin of Doctrine's queries, and the backtraces it needs
        ajax_replace: ~         # true or false sets web_profiler.toolbar.ajax_replace; ~ leaves it alone
```

`draggable`, `resizable` and `minimizable` belong to the floating toolbar: with `floating: false` they
do nothing. With every switch off, the toolbar is byte for byte the one Symfony ships.

`hide_when` is for pages that animate their own changes: `hide_when: 'html.is-loading'` hides the
toolbar while a transition runs, so it is not the only thing left on screen.

Everything the pack shows is inside the toolbar's own element (`.sf-toolbar`, `#sfwdt…`), the
handle included. A page that tells its own clicks from the toolbar's by those selectors (a cookie
panel that closes on a click elsewhere, say) needs no other one.

The locale panel is a data collector named `locale`, the Omnisense panel one named `omnisense`. If
your application already has one by either name, switch the pack's off.

`packages` takes shell patterns on the package names (`fnmatch()`); a name is listed when a pattern
matches it and no pattern starting with `!` does. Replaced or provided names are not packages of their
own and are never listed or offered.

The catalogue is read from Packagist's public API (`packages/list.json?vendor=…`, then
`repo.packagist.org/p2/<name>.json` for each package) only when the Omnisense panel is shown in the
profiler: neither a page nor its toolbar ever calls the network. It asks about the vendors of the
packages installed and those of `catalogue_vendors` (by default the omni vendors that publish on
Packagist), offers only names `packages` matches, and leaves out abandoned packages and those with
no stable release. Each vendor's answer is kept a day in `cache.app`; a vendor Packagist did not
answer for is asked again ten minutes later, and offline the tab says "Catalogue unavailable". It
needs an `http_client` service (`symfony/http-client`); without one the catalogue is unavailable.
The first time, the panel waits for a few hundred small requests, sent side by side.

`query_origin` needs DoctrineBundle and debug; without them it does nothing. It adds
`profiling_collect_backtrace: true` to every connection of `doctrine.dbal`, before the application's
own configuration: a connection that sets `profiling_collect_backtrace` itself keeps its value, and
without backtraces DoctrineBundle's panel is shown as it ships. Collecting a backtrace per query costs
a little time and memory on pages with many queries; `query_origin: false` leaves DoctrineBundle's
setting alone.

## How it works

The pack puts its templates in front of three of WebProfilerBundle's and of DoctrineBundle's panel,
and each of them starts from the original. Nothing of Symfony's is copied, so its changes keep coming through. The
details, and what is kept in the browser, are in [docs/how-it-works.md](docs/how-it-works.md).

## Tests

```bash
composer install
vendor/bin/phpunit
```

`tests/App` is a three-bundle application. To see the toolbar in a browser:

```bash
php -S localhost:8000 -t tests/App/public tests/App/public/index.php
# PACK=off php -S ... for the toolbar as Symfony ships it; PACK='{"floating":false}' for a configuration
```

`/en/page/bottom-nav` is a page with a navigation fixed along the bottom of the window, to see the
toolbar keep above it; `/en/page/cookie-panel` adds a cookie question floating over that navigation,
to see the toolbar keep clear of its buttons, open them out ("Customise") and come back down once it
is answered. `/en/page/fixed-menu` is a long page with a "Menu" button fixed in the bottom right
corner, under which the toolbar stays put, the page scrolling above it; `/en/page/countdown` an
introduction laid over the whole window, hiding the footer, with a cookie question counting down
every second, under which the toolbar stays put.

## Licence

MIT. The toolbar's design was first written for [omnibase](https://github.com/glitchr-studio/omnibase).
