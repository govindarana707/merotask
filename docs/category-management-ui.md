# Category Management UI

Category Management is currently a frontend-only preview. The shared demo definition in `app/Data/demo_categories.php` contains the initial category names and icon identifiers used by the Categories page, Add Task and Edit Task forms, Add and Edit Recurring Task forms, and task previews.

Each category has only two fields: a name and an outline icon. A shared accessible category selector displays both in its options and requires an explicit selection. Task Edit updates only the category name and icon in the current page's temporary preview; all other task values remain unchanged. Recurring task Add and Edit continue to update their own in-memory preview.

The Categories page supports adding, editing, and deleting categories in in-memory JavaScript state. Changes reset when the page is reloaded or left. A category added or changed there does not persist or propagate to the task forms. No browser storage, API endpoint, or database is used; none of these preview changes persist.

## Future backend requirement

When category deletion is implemented in the backend, the server must prevent deleting a category that is referenced by existing tasks. This UI preview does not check task references or implement that rule.

Category Management is UI-only and is not backend-complete.
