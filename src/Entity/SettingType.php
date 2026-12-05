<?php

declare(strict_types=1);

namespace App\Entity;

enum SettingType: string
{
    case String   = 'string';
    case Integer  = 'integer';
    case Boolean  = 'boolean';
    case Choice   = 'choice';
    case RichText = 'richtext';
    case Pdf      = 'pdf';
    /** El encabezado o el pie de los documentos: HTML con tablas y marcadores (saneador app.doc_layout). */
    case Layout   = 'layout';
    /** Una imagen (un logotipo): el valor es el nombre del fichero, que se guarda aparte (SettingFile). */
    case Image    = 'image';
}
