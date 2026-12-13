# Changelog

All notable changes to this project are documented here. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the
project follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Fixed

- The OpenAI-compatible adapter refuses a base URL whose host is, or
  resolves to, a private, loopback, link-local, carrier-NAT or reserved
  address (IPv4 and IPv6), so the API key is no longer sent to an internal
  service. The check runs when settings are validated and again before every
  call. A self-hosted model server needs the new **Allow a private or local
  address** box, which is also required for `http://`. Saving settings now
  says when the adapter will refuse to run (#20).
- Saving settings, the review actions and undo no longer end in a fatal
  TypeError. The `admin_post_*` handlers are now added with no accepted
  arguments, because core fires those hooks with none and pads the empty
  list with `''`. A new test fires each form through `do_action()`, and the
  test stub of `do_action()` now pads an empty list the same way (#9).
- The refusal check no longer rejects honest alt text that contains a
  refusal phrase mid-sentence, such as "a wheelchair user unable to climb
  steps" or a sign that reads "I can't believe it". A pattern now counts
  only where it opens the text or a sentence, and must end on a word
  boundary ("as an ai" no longer matches "as an aid"). Curly apostrophes
  match plain ones. The default patterns gain the first-person openings
  ("unfortunately, I", "unfortunately I", "I am unable", "I am not able",
  "I'm not able", "apologies", "my apologies", "sorry but", "sorry -"), and
  a first-person refusal about the image ("I cannot describe this image")
  counts anywhere in the text, so refusals main caught are still caught
  (#6). Quote marks and opening brackets before the first word of a
  sentence are skipped, so "(I'm sorry, but that is not possible.)" and a
  refusal in curly quotes or CJK corner brackets are still caught.
- README: the Composer install now works while the Packagist listing is
  pending. It adds the GitHub repository as a `vcs` source with
  `"no-api": true`, so no GitHub token is needed, and gives the steps that
  put the plugin in the site's plugins directory rather than `vendor/`:
  allowing and requiring `composer/installers`, and `installer-paths` when
  `composer.json` is not in the WordPress root (#7).

### Changed

- Only the shipped refusal patterns are anchored to the start of the text
  or a sentence. A pattern a site adds through
  `alt_text_fill_refusal_patterns` still matches anywhere in the text, as in
  0.1.0, so a pattern for a language where the refusal verb comes last
  (Hindi "... नहीं कर सकता") keeps working. Such patterns now also treat
  curly apostrophes as plain ones.

## [0.1.0] - 2026-11-19

### Added

- Scan of the media library by ID range with a resumable cursor; empty,
  whitespace-only and (opt-in) weak alt; exclusions by type, ID, upload
  date, size, post visibility and a filter that can only exclude.
- Context from the posts that use an image: parent, featured image, image
  block ID, class and URL, bounded; shared images get no post context.
- Image preparation: size choice, in-memory scaling to 1,024 px with GD or
  Imagick, a 4 MB limit, type from the bytes, offloaded media fetched from
  allowed hosts only, animated GIF and WebP skipped.
- Vision adapter interface, a reference adapter for OpenAI-compatible chat
  completions endpoints with image parts, and a fake adapter.
- Answer parsing, cleaning, rejection rules and review flags.
- Review list under Media, attachment box, settings screen with status,
  runs and history tabs, Site Health test.
- Writes with an exact-previous-state history entry; undo of one entry, a
  run, or everything since a time.
- Dry run, dry-run-only mode for new installs, per-run cap, daily call
  cap, money cap from reported tokens and operator prices, kill switch,
  circuit breaker, rate-limit wait, run lock.
- Optional spend-meter, gen-queue and prompt-library integration.
- Opt-in render fill.
- WP-CLI command `wp alt-text-fill` with exit codes 0 to 3.
- Uninstall that removes the plugin's data and never touches alt text.

[Unreleased]: https://github.com/IndianOpinion/alt-text-fill/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/IndianOpinion/alt-text-fill/releases/tag/v0.1.0
