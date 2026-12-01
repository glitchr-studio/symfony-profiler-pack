# Changelog

## [1.1.0] - Unreleased

### Added

- An Omnisense block and its profiler panel (`omnisense_panel`, collector `omnisense`), the successor of omnibase 3's
  "Base" panel. Installed: the application's Composer package and the installed packages whose names match `packages`
  (shell patterns, `!` to leave out; by default `glitchr/*` and the `omni*/*` families, not `omnipay/*`), by vendor,
  with their version, the commit Composer installed and, for a git checkout, the branch and commit checked out,
  flagged when they differ; read from `Composer\InstalledVersions` and the checkout's `.git` files, no command is
  run. Available (`catalogue`, `catalogue_vendors`): the packages of those families the application could install,
  from Packagist's public API, with their latest stable version, description and `composer require` line; an
  installed package with a newer stable release gets an "update available" badge. Packagist is asked only when the
  panel is shown, never while a request is collected; answers kept a day in `cache.app`, failures retried after ten
  minutes, "Catalogue unavailable" offline; abandoned packages left out.
- The origin of Doctrine's queries (`query_origin`): DoctrineBundle's panel says, under each query, the line of the
  application that asked for it, and lists those lines, the busiest first. The backtraces it reads are
  DoctrineBundle's (`profiling_collect_backtrace`), turned on in debug for every connection that does not set it.
  Only the panel's template is extended; DoctrineBundle's collector is left as it is.

## [1.0.3] - 2026-11-24

### Fixed

- The blocks Symfony puts at the right end of the toolbar (its version, the PHP configuration) are there again: the
  floating toolbar is a flex row, where the core's `float: right` does nothing, so they followed the other blocks.

## [1.0.2] - 2026-11-24

### Changed

- Sent aside (a double click or a double tap on the handle), the floating toolbar leaves only the grip at the end of
  its handle in the window, the two lines, at the left edge: the whole handle stayed, the close button with it. A
  double click on the grip brings it back. A toolbar dragged to the left edge can go as far.
- The toolbar no longer slows a busy page. The page's fixed layers (a cookie question, a bottom bar) are found by one
  walk of the document instead of hit tests under a grid of points, which cost seconds on a page of thousands of drawn
  shapes. A change of the page is measured when the browser is idle, every change of a burst in one pass, instead of
  in the next frame: a page changing on every frame (a line typed letter by letter) no longer lags while it scrolls.
  Text changes, and transitions or animations of anything but a panel, no longer start a pass.

## [1.0.1] - 2026-11-20

### Changed

- The floating toolbar no longer moves because of the page's own content. It climbed up to 160px at the end of the
  page to clear the footer's links, and kept clear of controls fixed in the window, re-decided on every scroll: it
  read as a toolbar jumping for no reason. Open and docked along the bottom of the window, it now gives the page
  room under it (`--profiler-pack-room` on `<html>`, added as padding below the document's end), so the footer's last
  line scrolls up above it. It still makes way for the page's panels (a cookie question, a dialog), decided when one
  comes, goes or changes size, never on a scroll, and never while the pointer is over the toolbar.

## [1.0.0] - 2026-11-13

The first tagged release: `composer require --dev glitchr/symfony-profiler-pack` installs it in a project with
Composer's default minimum-stability. PHP 8.2, Symfony 7.4 or 8.1 and later.

### Added

- A floating web debug toolbar: a rounded bar over the page, moved by its handle (mouse or finger), resized by its
  left edge, folded by a double click on that edge, sent aside by a double click on the handle; its place and width
  kept by the browser, kept inside the window and clear of the page's fixed bars and open panels
  (`data-toolbar-avoid` for anything else), left where a hand puts it. Its pointer, mouse, touch and key events do not
  reach the page's listeners.
- On a phone (below 768px or under a finger), the toolbar in one piece across the window, clear of the safe area.
- A locale block: the request's locale, the default one, the timezone, the same page in each other enabled locale.
- Profiler pages that use the window's whole width.
- Two fixes of the toolbar as Symfony ships it: no unstyled "Loading the web debug toolbar..." while it loads, no
  script error from a block without details; and its stylesheet, linked in the body, no longer holds the page's
  scripts back.
- Each feature has its switch (`profiler_pack.*`); with every switch off the toolbar is exactly Symfony's.

### Fixed

- The test comparing the toolbar with every switch off to Symfony's own replaces each answer's nonces wherever they
  are: Symfony 8.1's toolbar also writes them in its script (the `X-SymfonyProfiler-*-Nonce` headers of its
  requests), which made the two answers differ by their random nonces alone.
- CI: the Symfony 8.0 row is gone (every 8.0 release is affected by the advisory PKSA-jvt1-tggb-8w72, so Composer
  refuses to install it; 7.4.23 and 8.1.11 have the fix); actions pinned by commit; `release.yml` publishes a tag
  after the CI passes on it.
