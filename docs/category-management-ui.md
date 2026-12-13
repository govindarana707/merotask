# Category Management UI

Category Management is currently a frontend-only preview. The shared demo definition in `app/Data/demo_categories.php` contains the initial category names and icon identifiers used by the Categories page, Add Task form, and Add Recurring Task form.

Each category has only two fields: a name and an outline icon. The Categories page supports adding, editing, and deleting categories in in-memory JavaScript state. These changes are temporary and reset when the page is reloaded or left; no browser storage, API endpoint, database, or task data is modified.

The task forms render their category options from the shared static definition. A category added or changed in the Categories page does not persist or propagate to those separate pages.

## Future backend requirement

When category deletion is implemented in the backend, the server must prevent deleting a category that is referenced by existing tasks. This UI preview does not check task references or implement that rule.

Category Management is UI-only and is not backend-complete.
