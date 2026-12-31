# Upgrading from 4.7.7 to 4.7.8

Please refer to the upgrade instructions corresponding to your installation method.

- [Composer Installation App Starter Upgrading](installing_composer.md#upgrading)
- [Composer Installation Adding CodeIgniter4 to an Existing Project Upgrading](installing_composer.md#upgrading_1)
- [Manual Installation Upgrading](installing_manual.md#upgrading)

## Mandatory File Changes

## Breaking Changes

### Transactions with Strict Mode Disabled

With [strict mode](../database/transactions.md#strict-mode) disabled, when `transComplete()` rolls back a nested transaction, the outermost `transComplete()` now rolls back the whole transaction and returns `false`, as do any later nested ones. Previously, the outermost transaction could commit. If your application relied on that to keep the outer writes, move the optional work into a separate transaction that runs after the outer one has completed.

### Null Bytes in Dates

The `valid_date` rule now rejects strings containing a null byte (`\0`) with or without a date format. Without a format, values such as `"2025-01-03\0"` could previously pass validation and retain the null byte in `getValidated()`. If your application imports dates from null-padded fields, remove the padding before validation.

### Exit Status of Migration Commands

The `migrate`, `migrate:rollback`, and `migrate:refresh` commands now exit with a non-zero status when they fail. Previously, they exited with a success status, so a deployment script could continue after a failed migration. A script that stops on a failed command now stops there. `migrate:refresh` also no longer runs the migrations when the rollback fails.

## Breaking Enhancements

## Project Files

Some files in the **project space** (root, app, public, writable) received updates. Due to these files being outside of the **system** scope they will not be changed without your intervention.

!!! note "Note"
    There are some third-party CodeIgniter modules available to assist with merging changes to the project space: [Explore on Packagist](https://packagist.org/explore/?query=codeigniter4%20updates).

### Content Changes

The following files received significant changes (including deprecations or visual adjustments) and it is recommended that you merge the updated versions with your application:

#### Config

- @TODO

### All Changes

This is a list of all files in the **project space** that received changes; many will be simple comments or formatting that have no effect on the runtime:

- @TODO
