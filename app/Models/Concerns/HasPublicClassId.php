<?php

namespace App\Models\Concerns;

use App\Support\PublicClassId;

/**
 * Gives a class a public ID when it's created ("cls_…" for a regular class,
 * "nstp_…" for an NSTP class): random, never reused, and the same for the
 * teacher and every student, so school apps signed in through "Continue with
 * SIS-OCC" can tell which class people share. The model sets PUBLIC_ID_PREFIX.
 */
trait HasPublicClassId
{
    public static function bootHasPublicClassId(): void
    {
        static::creating(function ($class) {
            if (empty($class->public_id) && PublicClassId::ready()) {
                $class->public_id = PublicClassId::generate(static::PUBLIC_ID_PREFIX);
            }
        });
    }
}
