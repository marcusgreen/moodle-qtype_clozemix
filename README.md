# Moodle Cloze mix question type

[![Moodle Support](https://img.shields.io/badge/Moodle-%3E%3D%204.5-blue)](https://github.com/marcusgreen/moodle-qtype_clozemix)

*by Marcus Green*

## Try in Moodle Playground

Click the badge below to open this plugin instantly in
[Moodle Playground](https://moodle-playground.com), a full Moodle site
running in the browser, with no local install. The demo boots into a
ready-to-play quiz, "Testing Cloze mix!", with sample questions using the
simple syntax, keywords, numerical and case-sensitive gaps, and the classic
syntax. To try the source editor and the Insert/Edit gap form, edit one of
the questions from the course question bank.

<a href="https://moodle-playground.com/?blueprint-url=https://raw.githubusercontent.com/marcusgreen/moodle-qtype_clozemix/refs/heads/main/blueprint.json" target="_blank" rel="noopener"><img src="https://raw.githubusercontent.com/ateeducacion/action-moodle-playground-pr-preview/refs/heads/main/assets/playground-preview-button.svg" alt="Preview in Moodle Playground" width="200"></a>

If you have opened the demo before and see "questions with invalid types"
or an older version, open the Playground side panel (top right) and click
**Reset Playground**. The Playground keeps your earlier site in the browser
and does not always reinstall the plugin when the demo changes.

**Cloze mix** is a Moodle question type for passages of text with embedded
sub-questions: short answer, numerical, multiple choice and multiple
response. It is a fork of the core Embedded answers (Cloze) question type
(`qtype_multianswer`). It adds a **simpler, readable syntax** and a
**source editor with completion, inline checks and an Insert/Edit gap
form**, so teachers do not have to memorise the classic `{1:MCVS:=…~…}`
codes.

```
The capital of France is {Paris | Berlin | Madrid}, and the capital of Japan is {Tokyo}.
```

The classic Cloze syntax still works unchanged, and both syntaxes can be
mixed in one question.

- **Source code**: <https://github.com/marcusgreen/moodle-qtype_clozemix>
- **User guide**: [`docs/userdocs.md`](./docs/userdocs.md)

## Key features

- **Simple syntax**: `{Paris | Berlin}` is a drop-down where the first answer is
  correct, `{Tokyo}` is a short answer and `{42 ±0.5}` is numerical. The type
  is detected automatically.
- **Readable keywords** when you need them: `{2 pts shuffled vertical: A | B | C}`,
  `{sa case: Paris}`, `{checkboxes: =Apple | =Banana | Burger}`.
- **Placeholder text and gap width**: `{placeholder "one word": Paris}` shows
  a hint in the empty box, and `{size 20: Paris}` sets its width.
- **Full classic Cloze compatibility**: existing `{1:MC:=A~B}` questions,
  imports and exports keep working.
- **Source editor** (CodeMirror 6) that you switch to from the normal
  rich-text editor:
  - **Completion** for block templates, keywords, classic type codes and answer
    prefixes (`=`, `50%`, `*`, `#feedback`, `±`).
  - **Hover help** that explains keywords and type codes.
  - **Inline checks** that underline unclosed braces, unknown codes or keywords,
    conflicting keywords, empty answers and comma-separated answer lists.
- **Insert/Edit gap form**: click **{ } Insert gap** (or press **Alt+Enter**)
  to build a gap with a form. The type, layout, shuffle, marks and each
  answer's grade, feedback and tolerance are separate fields, and a live
  preview shows the result. Put the cursor inside an existing `{…}` block and
  the button becomes **{ } Edit gap** and loads that block into the form.
- **Decode and verify** on the edit form lists every sub-question as parsed,
  before you save.
- **Backup/restore** and **Moodle XML import/export**.

## How it works

Each `{…}` block in the question text is one sub-question. Everything except
the answers is optional:

```
{ [N pts:] [keywords:] answer | answer | answer }
```

| You write | You get |
|---|---|
| `{Paris}` | Short answer, *Paris* correct |
| `{Paris \| Berlin \| Madrid}` | Drop-down, first answer correct |
| `{42 ±0.5}` | Numerical, accepted error 0.5 |
| `{2 pts sa case: Paris}` | Case-sensitive short answer worth 2 marks |
| `{shuffled vertical: A \| B \| C}` | Vertical radio buttons, shuffled |
| `{checkboxes: =Apple \| =Banana \| Burger}` | Multiple response, Burger is a distractor |
| `{sa: %-25%Wrong #Not quite \| =Right}` | Per-answer fractions and feedback |
| `{1:MCVS:=A~B~C}` | Classic syntax, still supported |

The [user guide](./docs/userdocs.md) covers the full syntax, the source
editor and troubleshooting.

## Requirements

- **Moodle 4.5** or later (developed and tested on Moodle 5.3).
- JavaScript in the browser for the source editor. Without it, the question
  text field works as the standard editor.

## Installation

Install with git:

```bash
cd /path/to/moodle
git clone https://github.com/marcusgreen/moodle-qtype_clozemix.git question/type/clozemix
```

On Moodle 5.1 and later, where the code lives under `public/`, clone into
`public/question/type/clozemix` instead.

Then visit *Site administration → Notifications* as an administrator, or run
the upgrade from the command line:

```bash
php admin/cli/upgrade.php
```

## Configuration

The simple syntax is on by default. An administrator can switch it off
site-wide so that only classic blocks are parsed:

```bash
php admin/cli/cfg.php --component=qtype_clozemix --name=simple_syntax --set=0
```

## Code architecture (for contributors)

- **`questiontype.php`**: Parses both syntaxes
  (`qtype_clozemix_parse_simple_block()`, `qtype_clozemix_parse_legacy_block()`),
  validates questions, and handles saving, import and export.
- **`question.php`** / **`renderer.php`**: Runs and displays attempts.
- **`edit_clozemix_form.php`**: The edit form with Decode and verify, and the
  source editor setup.
- **`amd/src/editor.js`**: The CodeMirror source editor and the
  rich-text/source toggle.
- **`amd/src/cloze-context.js`**: Completion, hover and inline checks.
  Plain logic with no DOM.
- **`amd/src/cloze-block.js`** / **`amd/src/cloze-dialogue.js`**: The
  Insert/Edit gap form. Its parser and serialiser have no DOM code.
- **`templates/cloze_dialogue.mustache`**: Markup for the gap form.
- **`amd/src/codemirror-lazy.js`**: A prebuilt CodeMirror 6 bundle. See
  [`docs/build-codemirror-lazy.md`](./docs/build-codemirror-lazy.md) to
  rebuild it.
- **`tests/`**: PHPUnit and Behat tests.

## Credits

- Based on the core Moodle **Embedded answers (Cloze)** question type
  (`qtype_multianswer`).
- The Insert/Edit gap form was inspired by
  [`tiny_cloze`](https://github.com/srobotta/moodle-tiny_cloze) by
  Stephan Robotta / MoodleDACH.
- The source editor uses [CodeMirror 6](https://codemirror.net/) (MIT).

## License

This plugin is licensed under the
[GNU GPL v3 or later](https://www.gnu.org/licenses/gpl-3.0.html). See
[`LICENSE`](./LICENSE) for the full text.
