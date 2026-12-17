# Changelog

## 2.1.1 (fork)

- Security: the grid sort parameter (`_sort[column]`, `_sort[type]`, `_sort[cast]`) went into `orderByRaw()` / `JSON_EXTRACT()` without escaping: SQL injection for any logged-in admin user. It is now validated by `Grid\Model::normalizeSort()`.
- Security: the column sorter printed `_sort[type]` unescaped into the icon class; it now uses the validated value.
- Behaviour change: only a column name made of `[A-Za-z0-9_]` segments joined by `.`, `asc` / `desc` and a cast type from `SIGNED`, `UNSIGNED`, `CHAR`, `DATE`, `DATETIME`, `DECIMAL` are accepted; any other value disables the sort for the request. Casts passed to `sortable($cast)` that are not in the list (e.g. `DECIMAL(10,2)`, `FLOAT`) no longer sort: add them to `Grid\Model::$sortCastTypes` (e.g. in `app/Admin/bootstrap.php`) if you need them.

## 2.1.0 (fork)

- Package renamed to `arcplg/laravel-admin`, namespace renamed `Encore\Admin` -> `Arcplg\Admin` (see FORK.md and scripts/migrate-project.sh).
- Laravel 10 / 11 / 12 / 13 support, PHP >= 8.3.
- toastr partial: handles a session value that was flashed as an array.
- `doctrine/dbal` is optional; `admin:make` uses `Schema::getColumns()`.
- PHP 8.4+: explicit nullable parameter types.
- `Request::get()` replaced by `Request::input()`.
