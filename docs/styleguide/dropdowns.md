# Dropdowns

Give every trigger an accessible name. Use links for navigation, buttons for actions and labelled selects for form values. Keep the current choice distinct from the row under the pointer or keyboard focus. Support keyboard selection and Escape to dismiss a menu without changing the value.

## Standard menus

| Element | Light mode | Dark mode |
| --- | --- | --- |
| Surface | White | Zinc 700 |
| Border | Zinc 200 | Zinc 600 |
| Hover or keyboard highlight | Zinc 50 | Zinc 600 |
| Current or selected item | Teal 700, semibold | Teal 300, semibold |

Use a 1px border, 4px corners and a subtle shadow. Give the menu 8px of padding and scroll padding. Give each row 12px of horizontal padding and 10px of vertical padding. Scroll within the menu at a maximum height of 75dvh. Keep the menu inside the viewport and the focused row in view.

## Compact search results

For a compact picker such as mention suggestions, use 4px of menu and scroll padding, 13px text on a 16px line, and 16px horizontal and 6px vertical row padding. Bound the minimum width to the smaller of 19rem and the viewport width minus 2rem. Put the check after the label so names line up.

## Creating a record from search

Only offer **Add new …** when the user can create that kind of record in the current context. Show it for a nonblank search with no matches, even when the list starts empty. Mention suggestions only look up existing people.

Support pointer and keyboard activation. Open the normal creation form in a modal, prefill the trimmed search text and retain the parent context. Show [validation errors](form-validation.md) inside the modal. Select the new record on success. Cancel and Escape preserve the previous choice. In either case, keep the rest of the draft and return focus to the picker.

## Implementation in Anslet

[Shared dropdown styles](../../resources/views/dropdowns.css) apply Frgl’s menu colours, spacing and selection states to standalone Blade views. Hosts need no Flux, Livewire or Tailwind setup. Use a native `select` for a single form value. Browsers with `appearance: base-select` support style the open picker. Other browsers keep their system picker, including its keyboard and touch behaviour.

Use `aria-current="page"` on the current navigation link. Follow the [mention picker](../../resources/views/sections/mention-picker.blade.php) for a listbox that keeps focus in a text field. It connects the active option through `aria-activedescendant` and marks that option with `aria-selected="true"`. Keep the [editor menu styles](../../resources/js/editor.css) in sync when rebuilding the editor.
