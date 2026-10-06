<?php

/**
 * Parent — placeholder shim for ParentModel.
 *
 * "parent" is a fully reserved word in PHP: it cannot be declared as a
 * class/interface/trait name, and even class_alias() rejects it
 * ("Cannot use ... as a class alias as it is reserved"). There is therefore
 * no possible class called App\Models\Parent in this codebase.
 *
 * This file exists so the PSR-4 path resolves without a fatal error and to
 * point anyone (or any tool) expecting a "Parent model" at the real
 * implementation, which lives in ParentModel.php under the same namespace.
 */
