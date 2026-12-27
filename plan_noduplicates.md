# Plan: No Duplicates mode for Cloze mix

Port of the Gapfill "No Duplicates Mode"
(<https://docs.moodle.org/503/en/Gapfill_question_type#No_Duplicates_Mode>)
to qtype_clozemix.

## What Gapfill does

For questions like "Name the colours of Olympic medals", every gap accepts
the same set of answers (`[gold|silver|bronze]` three times). With
**No duplicates** ticked:

- each correct answer earns marks only the **first** time it is used;
- a repeated correct answer still shows a **green tick** (it is a correct
  answer) but gets a **yellow background** and no mark;
- the feedback adds "Credit is partial because you have duplicate answers".

Gapfill implements this in `question::discard_duplicates()` (called from
`grade_response()` and `compute_final_grade()`), in
`renderer::get_input_class()` (the `correctduplicate` class) and in
`renderer::get_duplicate_feedback()`.

## How it maps onto Cloze mix

In Cloze mix every gap is a separate sub-question with its own answers, so
the medals example is written as:

```
Name the three Olympic medal colours:
{sa: gold | silver | bronze}, {sa: gold | silver | bronze} and {sa: gold | silver | bronze}.
```

Without the option, `gold, gold, gold` scores 3/3. With it, the score is 1/3.

**Definition.** A gap is a *duplicate* when:

1. it took part in the comparison (see "Which gaps" below);
2. its response earns credit (fraction > 0); and
3. an earlier gap (in text order) already earned credit with an equal
   response.

The first occurrence keeps its credit and later ones score 0. Wrong answers
are never duplicates, so they keep their own grading.

**Which gaps take part.** Short-answer, numerical and single-answer
multiple-choice gaps, compared only with other gaps that have the same
answer list (see Decisions). Multi-response (`checkboxes:` / `MR`) gaps are left
out, because their response is a set of ticks rather than one answer.

**Equal responses.**
- Short answer: trimmed text. The comparison ignores case unless the gap is
  case-sensitive (`case` / `SAC`), matching how the gap itself is marked.
- Numerical: by numeric value, after converting the decimal separator, so
  `3.14`, `3,14` and `3.140` are equal.
- Multiple choice: the chosen answer's text, with tags stripped. The
  comparison uses the text, not the answer id, because each gap has its own
  answer ids.
- Gaps of different types can be in the same group if their answer lists
  match, for example a `gold | silver | bronze` short answer and a
  drop-down with the same three choices.

## Changes

### Storage
- `db/install.xml`: new field `question_clozemix.noduplicates`
  (int(1), NOT NULL, default 0).
- `db/upgrade.php`: an upgrade step that adds the field, plus a
  `version.php` bump. Existing questions default to 0, so they behave as
  before.
- `questiontype.php`:
  - `get_question_options()` loads the field;
  - `save_question_options()` stores it (on both the insert and the update
    path);
  - `initialise_question_instance()` copies it to the question object.

### Edit form (`edit_clozemix_form.php`)
- Add an advanced `advcheckbox` called `noduplicates` with a help button,
  like Gapfill's, under the question text. `set_data()` fills it from
  `options`.
- Changing only this option must **not** trigger the "used in a quiz /
  confirm" warning, which only looks at sub-question changes today.

### Grading (`question.php`)
- New public property `$noduplicates`.
- New helper `get_duplicate_places(array $response): array`. It walks the
  places in order, normalises each gap's response with the rules above,
  keeps the gaps that earn credit, and returns the places whose value was
  already seen. The grading code and the renderer both use it.
- `grade_response()`: gaps in `get_duplicate_places()` add 0 to
  `$fractionsum`, and the overall state is combined as *partial*.
- `compute_final_grade()` (interactive with multiple tries): after working
  out each gap's countback score, set the score of the duplicate places in
  the final response to 0.
- `get_num_parts_right()`: leave duplicates out of the "right" count, so the
  "You have N parts correct" message matches the marks.
- `clear_wrong_from_response()`: keep duplicates. They are correct answers,
  so "Try again" must not clear them. This matches Gapfill, where they keep
  their tick.

### Display (`renderer.php`)
- The text-field and inline multiple-choice gap renderers add a
  `correctduplicate` class to duplicate gaps. They keep the tick icon but
  use a yellow background, defined in `styles.css` the same way as
  Gapfill's.
- `formulation_and_controls()`: when `$options->feedback` is on and the
  last response has duplicates, add a line after the question text saying
  "Credit is partial because you have duplicate answers."

### Backup, restore and XML
- Backup: add `noduplicates` to the `clozemix` element.
- Restore: no code change, because `process_clozemix()` inserts the whole
  record. Old backups without the field get the default 0.
- XML: write `<noduplicates>` in `export_to_xml()` and read it in
  `import_from_xml()` (both in `questiontype.php`). A missing element
  means 0.

### Strings and docs
- `lang/en/qtype_clozemix.php`: `noduplicates`, `noduplicates_help` and
  `duplicatepartialcredit`.
- `docs/userdocs.md`: a "No duplicates" section with the medals example and
  a screenshot.
- `blueprint.json`: optionally a fifth demo question using the option.

## Tests
- PHPUnit (`tests/question_test.php`):
  - duplicate short answers;
  - case-sensitive versus case-insensitive comparison;
  - numerical values written differently (`3.14` / `3,14`);
  - a multiple-choice gap and a text gap with the same answer;
  - a wrong answer repeated, which is never treated as a duplicate;
  - multi-response gaps left out;
  - the option switched off, which must keep today's behaviour.
- PHPUnit walkthrough (`tests/walkthrough_test.php`): deferred feedback and
  interactive with countback (marks, number of parts right, "Try again"
  keeps duplicates).
- PHPUnit: save/load round trip, backup/restore, and an upgrade test for the
  new field.
- Behat: tick the option in the form, attempt the question with a duplicate,
  then check the mark, the yellow highlight and the feedback line.

## Decisions
1. **Only gaps with the same answer list are compared.** Two gaps share an
   answer list when their sets of normalised answers (correct and
   incorrect, ignoring order and fractions) are equal. Unrelated gaps that
   happen to share one answer, such as two separate yes/no drop-downs with
   different wording, are compared only if their whole lists match. The
   "Equal responses" rules above apply within each group.
2. **"You have N parts correct" leaves duplicates out**, so it matches the
   marks.
3. **XML import/export now lives in the plugin** (`import_from_xml()` /
   `export_to_xml()`), with no core patch. Add `<noduplicates>` there when
   this feature is built.
