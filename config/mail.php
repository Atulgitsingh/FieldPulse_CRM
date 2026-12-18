<?php
/*
 * EMAIL SETTINGS  (emails are sent by the server, not by the user's mail app)
 *
 * Fill these in once. Example for Gmail:
 *   1) Google Account > Security > turn on 2-Step Verification
 *   2) Google Account > Security > App passwords > create one (16 letters)
 *   3) host smtp.gmail.com, port 587, encryption tls, username = your gmail, password = the app password
 * Other providers (Zoho, Outlook, Hostinger, your hosting mail) work the same way with their SMTP details.
 */
return [
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'encryption' => 'tls',            // 'tls' (port 587), 'ssl' (port 465) or '' (none)
    'username'   => 'yadavatul20023@gmail.com',               // e.g. yourname@gmail.com
    'password'   => 'nbllyebvuxprnbhe',            // leave empty to use the username
    'from_name'  => 'Fieldpulse', // the sender's own name is added automatically, e.g. "Atul via FieldPulse CRM"
    'timeout'    => 15,
];
