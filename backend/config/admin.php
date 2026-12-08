<?php

$slug = env('GLOSSARY_ADMIN_SLUG', '');

return [
    'slug' => is_string($slug) && preg_match('/\Amanage-[a-f0-9]{32}\z/', $slug) ? $slug : null,
];
