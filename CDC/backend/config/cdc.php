<?php

/*
 * CDC portal values shared across the backend (upgrade 3.8 adds more). Change a value here and every use follows.
 */
return [

    // Upgrade 1.3: what an API error says when the code that raised it gave no message of its own (or, for 5xx,
    // always: an internal error message is never shown). 422 keeps Laravel's field messages.
    'error_messages' => [
        400 => 'The request could not be read. Check what you entered and try again.',
        401 => 'Your session has ended. Sign in again to continue.',
        403 => 'You do not have permission to do this.',
        404 => 'Not found. It may have been removed, or the address is wrong.',
        405 => 'This action is not allowed here.',
        409 => 'This changed while you were working. Reload the page and try again.',
        413 => 'The file is too large.',
        419 => 'Your session has expired. Sign in again to continue.',
        422 => 'Some of the details are not valid. Check the highlighted fields.',
        429 => 'Too many requests. Wait a minute and try again.',
        500 => 'Something went wrong on our side. Try again; if it keeps happening, tell the CDC office.',
        503 => 'The portal is being updated. Try again in a few minutes.',
    ],

];
