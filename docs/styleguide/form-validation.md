# Form validation

Show errors after an unsuccessful submission. Name the field and explain how to fix it. For example, “Enter a channel name” tells the user what to do next.

## Rose tabs

Place one message immediately beneath its control, before any help text. Leave a 2px gap above the tab and an 8px inset on each side. Let it fit its content and wrap long words in the normal document flow, including in dialogs and scrolling editors. Use 10px horizontal and 6px vertical padding, 4px lower corners and a 3px rule on the leading edge. Set the text to 13px, medium weight, with a line height of 1.4.

| Element | Light mode | Dark mode |
| --- | --- | --- |
| Tab surface | Rose 50 | Rose 950 |
| Message | Rose 800 | Rose 200 |
| Leading rule | Rose 600 | Rose 400 |
| Invalid control | Red 600 | Red 400 |

Outline the visible control in red, 1px inside its border and 2px when focused. For a compound field, outline the whole control once. A valid field uses the usual thin gray focus border.

## Behaviour

- Focus the first visible invalid control. Preserve the draft and any useful help text.
- Mark the control with `aria-invalid="true"`. Append the tab’s unique ID to `aria-describedby` alongside existing hint IDs.
- When corrected, remove the tab, its ID from the description and the invalid state. Keep unrelated errors visible.
- Show a failure that applies to the whole action beside that action. Keep normal progress and success messages separate.

## Implementation in Anslet

Use the [form error component](../../resources/views/components/form-error.blade.php) directly after the control. Pass a Laravel field name, an optional named error bag for repeated forms, or an explicit message for a response rendered without a redirect. The component replaces dots and underscores with hyphens in the error ID and appends `-error`.

```blade
<label for="slug">Section slug</label>
<input id="slug" name="slug" type="text" required
       aria-describedby="{{ $errors->has('slug') ? 'slug-hint slug-error' : 'slug-hint' }}"
       @error('slug') aria-invalid="true" @enderror>
<x-anslet::form-error name="slug" />
<p id="slug-hint" class="hint">Use letters, numbers, hyphens or underscores.</p>
```

Put `data-control` on the shared border of a compound input and place its tab after that wrapper. Use `data-field-group` on a fieldset when one error applies to the whole group.

The [form script](../../resources/views/form-script.blade.php) handles native validation. Use `data-required-message` or `data-format-message` for a more specific correction. For an asynchronous response, call `window.AnsletForms.setError(field, message)` and `window.AnsletForms.focusFirst(field)` in field order. Pass an empty message to clear a tab. The [shared styles](../../resources/views/form-validation.css) also apply to an action failure rendered with `class="error"` and `role="alert"`.
