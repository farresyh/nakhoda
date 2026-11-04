<?php

/*
 * docs/adr.md ADR-101 — transcription hints for Analyze a Recording.
 *
 * The language hint is a fallback only: the organization's first enabled language
 * wins when it is set. The keyterms are the vocabulary a general Malay recogniser
 * gets wrong in this domain; each is at most five words and 50 characters, which
 * is the provider's limit, and they cost +20% on the transcription call.
 */
return [

    'language_default' => env('RECORDING_LANGUAGE_DEFAULT', 'ms'),

    'keyterms' => [
        'hibah',
        'faraid',
        'harta pusaka',
        'wasiat',
        'takaful',
        'insurans nyawa',
        'personal accident',
        'pelepasan cukai',
        'KWSP',
        'Tabung Haji',
        'caruman',
        'benefisiar',
        'panel hospital',
        'khairat kematian',
        'nilai serahan',
    ],

];
