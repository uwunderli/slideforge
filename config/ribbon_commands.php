<?php
/**
 * Katalog aller Ribbon-Befehle und -Widgets.
 * Befehle werden im Anpassungs-Dialog platziert; Widgets referenzieren PHP-Templates.
 *
 * @return list<array<string,mixed>>
 */
function ribbon_command_catalog(): array
{
    return [
        // --- Layout-Helfer ---
        ['id' => 'separator', 'kind' => 'separator', 'category' => 'start', 'labelKey' => 'ribbon.separator', 'icon' => 'separator', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        ['id' => 'row_separator', 'kind' => 'row_separator', 'category' => 'start', 'labelKey' => 'ribbon.row_separator', 'icon' => 'row_separator', 'visibleWhen' => ['canEdit']],

        // --- Start ---
        ['id' => 'ff_save', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'ff.save', 'icon' => 'save', 'shortcut' => 'Ctrl+S', 'allowInInput' => true, 'visibleWhen' => ['canEdit', 'ffFile'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'ff_save_copy', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'ff.save_copy', 'icon' => 'save_copy', 'shortcut' => 'Ctrl+Shift+S', 'visibleWhen' => ['canEdit', 'ffFile'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'ff_save_copy_only', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'ff.save_copy_only', 'icon' => 'save_copy_only', 'visibleWhen' => ['canEdit', 'ffFile'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'ff_save_template', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'ff.save_template', 'icon' => 'save_template', 'visibleWhen' => ['canEdit', 'ffFile'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'undo', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'editor.undo', 'icon' => 'undo', 'domId' => 'undoBtn', 'shortcut' => 'Ctrl+Z', 'visibleWhen' => ['canEdit']],
        ['id' => 'redo', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'editor.redo', 'icon' => 'redo', 'domId' => 'redoBtn', 'shortcut' => ['Ctrl+Y', 'Ctrl+Shift+Z'], 'visibleWhen' => ['canEdit']],
        ['id' => 'copy', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'props.copy', 'icon' => 'copy', 'domId' => 'copyObjBtn', 'shortcut' => 'Ctrl+C', 'visibleWhen' => ['canEdit'], 'disabled' => true],
        ['id' => 'cut', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'props.cut', 'icon' => 'cut', 'domId' => 'cutObjBtn', 'shortcut' => 'Ctrl+X', 'visibleWhen' => ['canEdit'], 'disabled' => true],
        ['id' => 'paste', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'editor.paste', 'icon' => 'paste', 'domId' => 'pasteBtn', 'shortcut' => 'Ctrl+V', 'visibleWhen' => ['canEdit'], 'disabled' => true, 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'duplicate', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'props.duplicate', 'icon' => 'duplicate', 'domId' => 'dupObjBtn', 'shortcut' => 'Ctrl+D', 'visibleWhen' => ['canEdit'], 'disabled' => true],
        // 4.10.0 (Urs 29.11.): Format übertragen (Pinsel) — Klick = einmal, Doppelklick = Dauer bis Esc; Kürzel = Format kopieren.
        ['id' => 'format_painter', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'format.painter', 'icon' => 'format_painter', 'shortcut' => 'Ctrl+Shift+C', 'visibleWhen' => ['canEdit']],
        ['id' => 'group', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'editor.group', 'icon' => 'group', 'domId' => 'groupObjBtn', 'shortcut' => 'Ctrl+G', 'visibleWhen' => ['canEdit'], 'disabled' => true],
        ['id' => 'ungroup', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'editor.ungroup', 'icon' => 'ungroup', 'domId' => 'ungroupObjBtn', 'shortcut' => 'Ctrl+Shift+G', 'visibleWhen' => ['canEdit'], 'disabled' => true],
        ['id' => 'spellcheck', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'spell.menu', 'icon' => 'spellcheck', 'domId' => 'spellcheckBtn', 'visibleWhen' => ['canEdit', 'spellcheckEnabled']],
        ['id' => 'find_replace', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'find.title', 'icon' => 'find_replace', 'domId' => 'findReplaceBtn', 'shortcut' => 'Ctrl+H', 'visibleWhen' => ['canEdit']],
        ['id' => 'notes_to_path', 'kind' => 'command', 'category' => 'start', 'labelKey' => 'notes.outline_title', 'icon' => 'notes_to_path', 'domId' => 'notesToPathBtn', 'visibleWhen' => ['canEdit']],

        // 4.0 (Urs 27.11.: «Ok, umsetzen»): Zeichen, Absatz und Schriftfarbe einzeln statt als feste Blöcke. kind 'field' = Element aus dem
        // Vorrat (templateId → data-widget-id in public/includes/editor_ribbon_start.php) mit eigener natürlicher Breite (gridSpan).
        // Fett/Kursiv/Unterstrichen/Marker übernehmen die bisherigen Kürzel-Einträge (gleiche IDs, Kürzel der Personen bleiben).
        ['id' => 'text_font', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.font', 'icon' => 'font', 'templateId' => 'field-text-font', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 5, 'rows' => 1]],
        ['id' => 'text_fontsize', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.font_size', 'icon' => 'font_size', 'templateId' => 'field-text-fontsize', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 1]],
        ['id' => 'text_bold', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.bold', 'icon' => 'bold', 'templateId' => 'field-text-bold', 'shortcut' => 'Ctrl+B', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_italic', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.italic', 'icon' => 'italic', 'templateId' => 'field-text-italic', 'shortcut' => 'Ctrl+I', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_underline', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.underline', 'icon' => 'underline', 'templateId' => 'field-text-underline', 'shortcut' => 'Ctrl+U', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_strike', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.strikethrough', 'icon' => 'strikethrough', 'templateId' => 'field-text-strike', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_uppercase', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.uppercase', 'icon' => 'uppercase', 'templateId' => 'field-text-uppercase', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_smallcaps', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.smallcaps', 'icon' => 'smallcaps', 'templateId' => 'field-text-smallcaps', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_bullet', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.bullet_list', 'icon' => 'bullet_list', 'templateId' => 'field-text-bullet', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_number', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.number_list', 'icon' => 'number_list', 'templateId' => 'field-text-number', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_lineheight', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.line_height', 'icon' => 'line_height', 'templateId' => 'field-text-lineheight', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 1]],
        ['id' => 'text_align_left', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.align_left', 'icon' => 'align_left', 'templateId' => 'field-text-align-left', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_align_center', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.align_center', 'icon' => 'align_center', 'templateId' => 'field-text-align-center', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_align_right', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.align_right', 'icon' => 'align_right', 'templateId' => 'field-text-align-right', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_letterspacing', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.letter_spacing', 'icon' => 'letter_spacing', 'templateId' => 'field-text-letterspacing', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 1]],
        ['id' => 'text_color_apply', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.color_apply', 'icon' => 'color_apply', 'templateId' => 'field-text-color-apply', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_color', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.group_text_color', 'icon' => 'text_color', 'templateId' => 'field-text-color', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 1]],
        ['id' => 'text_mark', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.mark_apply', 'icon' => 'mark_apply', 'templateId' => 'field-text-mark-apply', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_mark_color', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.mark_color', 'icon' => 'mark_color', 'templateId' => 'field-text-mark-color', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 1]],
        ['id' => 'text_mark_clear', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'ribbon.mark_clear', 'icon' => 'mark_clear', 'templateId' => 'field-text-mark-clear', 'allowInInput' => true, 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'text_opacity', 'kind' => 'field', 'category' => 'start', 'labelKey' => 'props.opacity', 'icon' => 'opacity', 'templateId' => 'field-text-opacity', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 4, 'rows' => 1]],
        ['id' => 'widget:templates', 'kind' => 'widget', 'category' => 'start', 'labelKey' => 'ribbon.group_templates', 'templateId' => 'widget-templates', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],

        // --- Einfügen ---
        ['id' => 'add_slide', 'kind' => 'trigger', 'category' => 'insert', 'labelKey' => 'editor.new_slide', 'icon' => 'add_slide', 'domId' => 'addSlideBtnRibbon', 'triggerId' => 'addSlideBtn', 'visibleWhen' => ['canEdit', 'showInsertSlides']],
        ['id' => 'delete_slides', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'editor.delete_slides', 'icon' => 'delete_slides', 'shortcut' => ['Entf', 'Backspace'], 'visibleWhen' => ['canEdit', 'showInsertSlides']],
        /* 3.12.0: Folien verschieben (Strg+Umschalt+↑/↓, 3.11.1) als Befehle im Katalog — Kürzel umstellbar; ←/→ bleiben feste Bühnen-Kürzel. */
        ['id' => 'slide_move_up', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'editor.slide_move_up', 'icon' => 'slide_move_up', 'shortcut' => ['Ctrl+Shift+Up', 'Ctrl+Shift+Left'], 'visibleWhen' => ['canEdit', 'showInsertSlides']],
        ['id' => 'slide_move_down', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'editor.slide_move_down', 'icon' => 'slide_move_down', 'shortcut' => ['Ctrl+Shift+Down', 'Ctrl+Shift+Right'], 'visibleWhen' => ['canEdit', 'showInsertSlides']],
        ['id' => 'tool:markdown-text', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.text_field', 'icon' => 'text_field', 'tool' => 'markdown-text', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:table', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.table', 'icon' => 'table', 'tool' => 'table', 'visibleWhen' => ['canEdit']],
        /* 3.12.48: Zeitstrahl (Ereignisse auf einem Strahl, Reiter «Zeitstrahl» rechts). */
        ['id' => 'tool:timeline', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.timeline', 'icon' => 'timeline', 'tool' => 'timeline', 'visibleWhen' => ['canEdit']],
        /* 4.13.0: Webseite einbinden (iframe in der Präsentation), Gruppe «Einbinden». */
        ['id' => 'tool:webseite', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.webseite', 'icon' => 'webseite', 'tool' => 'webseite', 'visibleWhen' => ['canEdit']],
        /* 4.13: Kalender (iCal/OfficeForge, Gruppe «Einbinden»). */
        ['id' => 'tool:kalender', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.kalender', 'icon' => 'calendar', 'tool' => 'kalender', 'visibleWhen' => ['canEdit']],
        /* 4.15.0: Datenfeld (Termine, Geburtstage, Uhr, Datum, Wetter; Gruppe «Einbinden»), Kürzel im Dialog «Ribbon anpassen». */
        ['id' => 'tool:datenfeld', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.datenfeld', 'icon' => 'datenfeld', 'tool' => 'datenfeld', 'visibleWhen' => ['canEdit']],
        /* 4.17.0: Dynamisches Textfeld (Textobjekt mit Marken {heute}, {wann:+1}, {termin.titel} …; Gruppe «Einbinden»), Kürzel im Dialog «Ribbon anpassen». */
        ['id' => 'tool:dyntext', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.dyntext', 'icon' => 'dyntext', 'tool' => 'dyntext', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:line', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.line', 'icon' => 'line', 'tool' => 'line', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:rect', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.rect', 'icon' => 'rect', 'tool' => 'rect', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:triangle', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.triangle', 'icon' => 'triangle', 'tool' => 'triangle', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:ellipse', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.ellipse', 'icon' => 'ellipse', 'tool' => 'ellipse', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:bracket', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.bracket', 'icon' => 'bracket', 'tool' => 'bracket', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:arrow', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.arrow', 'icon' => 'arrow', 'tool' => 'arrow', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:star', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.star', 'icon' => 'star', 'tool' => 'star', 'visibleWhen' => ['canEdit']],
        ['id' => 'tool:speech-bubble', 'kind' => 'tool', 'category' => 'insert', 'labelKey' => 'shape.speech_bubble', 'icon' => 'speech_bubble', 'tool' => 'speech-bubble', 'visibleWhen' => ['canEdit']],
        ['id' => 'media:image', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'shape.image', 'icon' => 'media_image', 'mediaAction' => 'image', 'visibleWhen' => ['canEdit']],
        ['id' => 'media:audio', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'shape.audio', 'icon' => 'media_audio', 'mediaAction' => 'audio', 'visibleWhen' => ['canEdit']],
        ['id' => 'media:video', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'shape.video', 'icon' => 'media_video', 'mediaAction' => 'video', 'visibleWhen' => ['canEdit']],
        /* 4.25.0: QR-Code aus Text/Adresse, wird als Bild eingefügt. */
        ['id' => 'media:qrcode', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'qr.title', 'icon' => 'qrcode', 'mediaAction' => 'qrcode', 'visibleWhen' => ['canEdit']],
        /* 4.29.0: Bibelvers aus der hinterlegten EPUB-Bibel als Textobjekt (Einstellungen › Bibeln). */
        ['id' => 'media:bible', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'bible.title', 'icon' => 'bible', 'mediaAction' => 'bible', 'visibleWhen' => ['canEdit']],
        // 4.18.0 (Urs 29.11.): Video bearbeiten — aktiv, wenn genau ein Video markiert ist; ohne Vorgabe-Kürzel (im Dialog einstellbar).
        ['id' => 'video_ausschnitt', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'video.ausschnitt', 'icon' => 'video_ausschnitt', 'visibleWhen' => ['canEdit'], 'disabled' => true, 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'video_in', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'video.in_here', 'icon' => 'video_in', 'visibleWhen' => ['canEdit'], 'disabled' => true, 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'video_out', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'video.out_here', 'icon' => 'video_out', 'visibleWhen' => ['canEdit'], 'disabled' => true, 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        /* 4.2: Medien-Bibliothek (MediaForge über HubMedia.choose); ersetzt den eigenen Pixabay-Dialog.
           4.11.7: Icons und Cliparts (media:iconify/media:openclipart) entfernt, Stock geht über die Medien-Bibliothek. */
        // 4.19.0 (Urs 30.11.): zum markierten Bild bzw. Hintergrundbild ähnliche Bilder in der Medien-Bibliothek suchen und ersetzen; ohne Vorgabe-Kürzel.
        // 4.20.0 (Urs 30.11.): markierte Bilder/Videos bzw. (ohne Markierung) Hintergrundbild/-video spiegeln, Umschalter (aria-pressed).
        ['id' => 'spiegeln_h', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'media_edit.flip_h', 'icon' => 'spiegeln_h', 'shortcut' => 'Ctrl+Alt+H', 'visibleWhen' => ['canEdit'], 'disabled' => true, 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'spiegeln_v', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'media_edit.flip_v', 'icon' => 'spiegeln_v', 'shortcut' => 'Ctrl+Alt+V', 'visibleWhen' => ['canEdit'], 'disabled' => true, 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'bild_aehnlich', 'kind' => 'command', 'category' => 'insert', 'labelKey' => 'mediathek.similar', 'icon' => 'bild_aehnlich', 'visibleWhen' => ['canEdit'], 'disabled' => true, 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'media:mediathek', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'mediathek.title', 'icon' => 'mediathek', 'mediaAction' => 'mediathek', 'visibleWhen' => ['canEdit']],
        ['id' => 'media:insert_presentation', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'insertpres.title', 'icon' => 'insert_presentation', 'mediaAction' => 'insert_presentation', 'visibleWhen' => ['canEdit', 'showInsertSlides']],
        ['id' => 'media:fromurl', 'kind' => 'media', 'category' => 'insert', 'labelKey' => 'fromurl.title', 'icon' => 'from_url', 'mediaAction' => 'fromurl', 'visibleWhen' => ['canEdit']],
        ['id' => 'widget:layout_elements', 'kind' => 'widget', 'category' => 'insert', 'labelKey' => 'editor.tab_elements', 'templateId' => 'widget-layout-elements', 'visibleWhen' => ['canEdit', 'layoutSetMode'], 'gridSpan' => ['cols' => 8, 'rows' => 2]],

        // --- Folie / Entwurf ---
        ['id' => 'bg:none', 'kind' => 'bgtype', 'category' => 'design', 'labelKey' => 'bg.none', 'icon' => 'bg_none', 'bgType' => 'none', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        // 4.0: Hintergrundfarbe als Einzelbefehl (kind 'field', Element im Vorrat: public/includes/editor_ribbon_design.php).
        ['id' => 'slide_bg_color', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'bg.color', 'icon' => 'text_color', 'templateId' => 'field-slide-bg-color', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 5, 'rows' => 1]],
        ['id' => 'bg:gradient', 'kind' => 'bgtype', 'category' => 'design', 'labelKey' => 'bg.gradient', 'icon' => 'bg_gradient', 'bgType' => 'gradient', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        ['id' => 'bg:image', 'kind' => 'bgtype', 'category' => 'design', 'labelKey' => 'bg.image', 'icon' => 'bg_image', 'bgType' => 'image', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        ['id' => 'bg:video', 'kind' => 'bgtype', 'category' => 'design', 'labelKey' => 'bg.video', 'icon' => 'bg_video', 'bgType' => 'video', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        // Bleibt ein Block (4.0 begründet): reine Vorschau des Folienhintergrunds mit «×» zum Entfernen von Bild/Video — kein Befehl, der sich zerlegen liesse.
        ['id' => 'widget:slide_bg_preview', 'kind' => 'widget', 'category' => 'design', 'labelKey' => 'ribbon.slide_bg_preview', 'icon' => 'bg_image', 'templateId' => 'widget-slide-bg-preview', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        // 4.0: Übergänge als Einzelknöpfe (vorher Block widget:slide_transition); Symbol/Beschriftung setzt editor.js (TRANSITION_OPTIONS).
        ['id' => 'transition_none', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'bg.transition_none', 'icon' => 'transition_none', 'templateId' => 'field-transition-none', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'transition_fade', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'bg.transition_fade', 'icon' => 'transition_fade', 'templateId' => 'field-transition-fade', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'transition_slide', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'bg.transition_slide', 'icon' => 'transition_slide', 'templateId' => 'field-transition-slide', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'transition_convex', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'bg.transition_convex', 'icon' => 'transition_convex', 'templateId' => 'field-transition-convex', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'transition_concave', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'bg.transition_concave', 'icon' => 'transition_concave', 'templateId' => 'field-transition-concave', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'transition_zoom', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'bg.transition_zoom', 'icon' => 'transition_zoom', 'templateId' => 'field-transition-zoom', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'slide_autoadvance', 'kind' => 'field', 'category' => 'design', 'labelKey' => 'ribbon.slide_autoadvance_short', 'icon' => 'clock', 'templateId' => 'field-slide-autoadvance', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'apply_transition_selected', 'kind' => 'command', 'category' => 'design', 'labelKey' => 'ribbon.slide_apply_selected_short', 'icon' => 'apply_selected', 'domId' => 'applyTransitionSelectedBtn', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        ['id' => 'apply_transition_all', 'kind' => 'command', 'category' => 'design', 'labelKey' => 'ribbon.slide_apply_all_short', 'icon' => 'apply_all', 'domId' => 'applyTransitionAllBtn', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],

        // --- Präsentation ---
        ['id' => 'present_mode', 'kind' => 'link', 'category' => 'present', 'labelKey' => 'ribbon.present_mode_short', 'icon' => 'present', 'domId' => 'presentModeLink', 'hrefKey' => 'present', 'shortcut' => 'F5', 'visibleWhen' => ['showPresentTab'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'show_on_device', 'kind' => 'command', 'category' => 'present', 'labelKey' => 'ribbon.show_on_device', 'icon' => 'device', 'visibleWhen' => ['showPresentTab'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        // 4.40.0: alle Bildschirme dieser Präsentation trennen (Editor bleibt offen)
        ['id' => 'bildschirme_trennen', 'kind' => 'command', 'category' => 'present', 'labelKey' => 'present.bildschirme_trennen', 'titleKey' => 'present.bildschirme_trennen_hint', 'icon' => 'device_off', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'show_progress', 'kind' => 'command', 'category' => 'present', 'labelKey' => 'ribbon.present_progress_short', 'icon' => 'progress_bar', 'domId' => 'showProgressToggle', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'show_controls', 'kind' => 'command', 'category' => 'present', 'labelKey' => 'ribbon.present_controls_short', 'icon' => 'navigation', 'domId' => 'showControlsToggle', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'export', 'kind' => 'command', 'category' => 'present', 'labelKey' => 'editor.export', 'icon' => 'export', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        // 4.0: Einstellungen als Einzelbefehle (vorher widget:settings_*); Breite und Höhe getrennt (vorher widget:settings_size).
        ['id' => 'settings_title', 'kind' => 'field', 'category' => 'present', 'labelKey' => 'ribbon.settings_title_short', 'icon' => 'text_field', 'templateId' => 'field-settings-title', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 6, 'rows' => 2]],
        ['id' => 'settings_width', 'kind' => 'field', 'category' => 'present', 'labelKey' => 'ribbon.settings_width', 'icon' => 'size_width', 'templateId' => 'field-settings-width', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 3, 'rows' => 1]],
        ['id' => 'settings_height', 'kind' => 'field', 'category' => 'present', 'labelKey' => 'ribbon.settings_height', 'icon' => 'size_height', 'templateId' => 'field-settings-height', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 3, 'rows' => 1]],
        ['id' => 'settings_margin', 'kind' => 'field', 'category' => 'present', 'labelKey' => 'ribbon.settings_margin_short', 'icon' => 'safe_margin', 'templateId' => 'field-settings-margin', 'visibleWhen' => ['canEdit'], 'gridSpan' => ['cols' => 3, 'rows' => 1]],
        ['id' => 'settings_duration', 'kind' => 'field', 'category' => 'present', 'labelKey' => 'ribbon.settings_duration_short', 'icon' => 'clock', 'templateId' => 'field-settings-duration', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 3, 'rows' => 1]],
        ['id' => 'settings_spellcheck', 'kind' => 'field', 'category' => 'present', 'labelKey' => 'ribbon.settings_spellcheck_short', 'icon' => 'spellcheck', 'templateId' => 'field-settings-spellcheck', 'visibleWhen' => ['canEdit', 'showPresentTab', 'spellcheckEnabled'], 'gridSpan' => ['cols' => 2, 'rows' => 2]],
        ['id' => 'settings_layout_set', 'kind' => 'field', 'category' => 'present', 'labelKey' => 'ribbon.settings_layout_set_short', 'icon' => 'master_slide', 'templateId' => 'field-settings-layout-set', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 4, 'rows' => 2]],

        // --- Ansicht ---
        ['id' => 'slide_grid_view', 'kind' => 'command', 'category' => 'view', 'labelKey' => 'editor.tab_slide_grid', 'icon' => 'grid', 'domId' => 'slideGridViewBtn', 'visibleWhen' => ['canEdit', 'showInsertSlides'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        ['id' => 'master_slide_nav', 'kind' => 'command', 'category' => 'view', 'labelKey' => 'editor.master_slide', 'icon' => 'master_slide', 'domId' => 'masterSlideNavBtn', 'visibleWhen' => ['showMasterSlideNav'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        ['id' => 'preview_tab', 'kind' => 'link', 'category' => 'view', 'labelKey' => 'ribbon.preview_tab_short', 'icon' => 'preview', 'domId' => 'previewTabLink', 'hrefKey' => 'preview', 'target' => '_blank', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        // 3.11.0 (Urs 27.11.): aktuelle Folie mit ihren Effekten im Editor abspielen (Überlagerung über der Bühne).
        ['id' => 'play_slide', 'kind' => 'command', 'category' => 'view', 'labelKey' => 'ribbon.play_slide_short', 'icon' => 'play_slide', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        // 3.8.0 (Urs 27.11.): «Auf Gerät» ersetzt «Fenster» und «Lokal» — Gerät (oder «Web»-Fenster) zeigt laufend die bearbeitete Folie.
        ['id' => 'preview_device', 'kind' => 'command', 'category' => 'view', 'labelKey' => 'ribbon.preview_device_short', 'icon' => 'device', 'visibleWhen' => ['canEdit', 'showPresentTab'], 'gridSpan' => ['cols' => 1, 'rows' => 2]],
        // --- Weitere Befehle (3.12.1, Urs 27.11.): nur Tastenkürzel, kein Knopf; im Dialog «Ribbon anpassen» › «Weitere Befehle».
        //     Handler in editor.js (SFShortcuts bzw. scope-Abfrage). shortcut als Liste = mehrere Vorgaben (Hub legt «Kürzel 2 …» an).
        //     scope: eigener Zusammenhang, doppelt nur dort geprüft (grid = Rasteransicht, play = Abspielen, stage = Folienfläche).
        ['id' => 'slide_prev', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_slides', 'labelKey' => 'shortcut.slide_prev', 'titleKey' => 'shortcut.slide_prev_hint', 'shortcut' => ['Up', 'Left', 'PageUp']],
        ['id' => 'slide_next', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_slides', 'labelKey' => 'shortcut.slide_next', 'titleKey' => 'shortcut.slide_next_hint', 'shortcut' => ['Down', 'Right', 'PageDown']],
        ['id' => 'slides_select_all', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_slides', 'labelKey' => 'shortcut.slides_select_all', 'titleKey' => 'shortcut.slides_select_all_hint', 'shortcut' => 'Ctrl+A'],
        ['id' => 'slides_extend_prev', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_slides', 'labelKey' => 'shortcut.slides_extend_prev', 'titleKey' => 'shortcut.slides_extend_hint', 'shortcut' => ['Shift+Up', 'Shift+Left']],
        ['id' => 'slides_extend_next', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_slides', 'labelKey' => 'shortcut.slides_extend_next', 'titleKey' => 'shortcut.slides_extend_hint', 'shortcut' => ['Shift+Down', 'Shift+Right']],
        ['id' => 'slide_first', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_slides', 'labelKey' => 'shortcut.slide_first', 'titleKey' => 'shortcut.slide_nav_hint', 'shortcut' => 'Home'],
        ['id' => 'slide_last', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_slides', 'labelKey' => 'shortcut.slide_last', 'titleKey' => 'shortcut.slide_nav_hint', 'shortcut' => 'End'],
        ['id' => 'present_current', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_present', 'labelKey' => 'shortcut.present_current', 'titleKey' => 'shortcut.present_current_hint', 'shortcut' => ['Shift+F5', 'Ctrl+P'], 'visibleWhen' => ['showPresentTab']],
        ['id' => 'notes_toggle', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_view', 'labelKey' => 'notes.hide_show', 'titleKey' => 'notes.hide_show', 'visibleWhen' => ['canEdit']],
        ['id' => 'notes_focus', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_view', 'labelKey' => 'shortcut.notes_focus', 'titleKey' => 'shortcut.notes_focus_hint'],
        ['id' => 'objects_select_all', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.objects_select_all', 'titleKey' => 'shortcut.objects_select_all_hint', 'shortcut' => 'Ctrl+A', 'visibleWhen' => ['canEdit']],
        ['id' => 'stage_layer_up', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.stage_layer_up', 'titleKey' => 'shortcut.stage_layer_hint', 'shortcut' => 'Ctrl+Up', 'visibleWhen' => ['canEdit']],
        ['id' => 'stage_layer_down', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.stage_layer_down', 'titleKey' => 'shortcut.stage_layer_hint', 'shortcut' => 'Ctrl+Down', 'visibleWhen' => ['canEdit']],
        ['id' => 'stage_layer_front', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.stage_layer_front', 'titleKey' => 'shortcut.stage_layer_hint', 'shortcut' => 'Ctrl+Shift+Up', 'visibleWhen' => ['canEdit']],
        ['id' => 'stage_layer_back', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.stage_layer_back', 'titleKey' => 'shortcut.stage_layer_hint', 'shortcut' => 'Ctrl+Shift+Down', 'visibleWhen' => ['canEdit']],
        ['id' => 'format_paste', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'format.paste', 'titleKey' => 'format.paste_hint', 'shortcut' => 'Ctrl+Shift+V', 'visibleWhen' => ['canEdit']],
        ['id' => 'format_painter_end', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'format.painter_end', 'titleKey' => 'format.painter_end_hint', 'shortcut' => 'Escape', 'visibleWhen' => ['canEdit']],
        ['id' => 'delete_objects', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.delete_objects', 'titleKey' => 'shortcut.delete_objects_hint', 'shortcut' => ['Entf', 'Backspace'], 'visibleWhen' => ['canEdit']],
        // 3.12.3 (Urs 27.11.): ←/→ auf der Folienfläche ohne Markierung spielen Effekte und Übergänge ab (wie Präsentation).
        ['id' => 'stage_play', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.stage_play', 'titleKey' => 'props.anim_play_hint', 'shortcut' => 'Ctrl+Enter', 'visibleWhen' => ['canEdit', 'showPresentTab']],
        ['id' => 'stage_play_next', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.stage_play_next', 'titleKey' => 'shortcut.stage_play_hint', 'shortcut' => ['Space', 'Enter', 'Right', 'Down', 'PageDown'], 'visibleWhen' => ['canEdit', 'showPresentTab']],
        ['id' => 'stage_play_prev', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'stage', 'groupKey' => 'shortcut.group_stage', 'labelKey' => 'shortcut.stage_play_prev', 'titleKey' => 'shortcut.stage_play_hint', 'shortcut' => ['Left', 'Up', 'PageUp'], 'visibleWhen' => ['canEdit', 'showPresentTab']],
        ['id' => 'grid_left', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'grid', 'groupKey' => 'shortcut.group_grid', 'labelKey' => 'shortcut.grid_left', 'titleKey' => 'shortcut.grid_hint', 'shortcut' => 'Left'],
        ['id' => 'grid_right', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'grid', 'groupKey' => 'shortcut.group_grid', 'labelKey' => 'shortcut.grid_right', 'titleKey' => 'shortcut.grid_hint', 'shortcut' => 'Right'],
        ['id' => 'grid_up', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'grid', 'groupKey' => 'shortcut.group_grid', 'labelKey' => 'shortcut.grid_up', 'titleKey' => 'shortcut.grid_hint', 'shortcut' => 'Up'],
        ['id' => 'grid_down', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'grid', 'groupKey' => 'shortcut.group_grid', 'labelKey' => 'shortcut.grid_down', 'titleKey' => 'shortcut.grid_hint', 'shortcut' => 'Down'],
        ['id' => 'grid_close', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'grid', 'groupKey' => 'shortcut.group_grid', 'labelKey' => 'shortcut.grid_close', 'titleKey' => 'shortcut.grid_close_hint', 'shortcut' => 'Escape'],
        ['id' => 'play_next', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'play', 'groupKey' => 'shortcut.group_play', 'labelKey' => 'shortcut.play_next', 'titleKey' => 'shortcut.play_hint', 'shortcut' => ['Space', 'Enter', 'Right', 'Down', 'PageDown'], 'visibleWhen' => ['canEdit', 'showPresentTab']],
        ['id' => 'play_prev', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'play', 'groupKey' => 'shortcut.group_play', 'labelKey' => 'shortcut.play_prev', 'titleKey' => 'shortcut.play_hint', 'shortcut' => ['Left', 'Up', 'PageUp'], 'visibleWhen' => ['canEdit', 'showPresentTab']],
        ['id' => 'play_close', 'kind' => 'shortcut', 'kuerzelOnly' => true, 'category' => '', 'scope' => 'play', 'groupKey' => 'shortcut.group_play', 'labelKey' => 'shortcut.play_close', 'titleKey' => 'shortcut.play_hint', 'shortcut' => 'Escape', 'visibleWhen' => ['canEdit', 'showPresentTab']],
        // 4.0: Zoom als Einzelbefehle (vorher widget:zoom); zoom_in/out/fit übernehmen die bisherigen Kürzel-Einträge (ohne Vorgabe-Kürzel, auch ohne Bearbeitungsrecht).
        ['id' => 'zoom_out', 'kind' => 'field', 'category' => 'view', 'labelKey' => 'shortcut.zoom_out', 'icon' => 'zoom_out', 'templateId' => 'field-zoom-out', 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'zoom_level', 'kind' => 'field', 'category' => 'view', 'labelKey' => 'ribbon.zoom_level', 'icon' => 'zoom_level', 'templateId' => 'field-zoom-level', 'gridSpan' => ['cols' => 2, 'rows' => 1]],
        ['id' => 'zoom_in', 'kind' => 'field', 'category' => 'view', 'labelKey' => 'shortcut.zoom_in', 'icon' => 'zoom_in', 'templateId' => 'field-zoom-in', 'gridSpan' => ['cols' => 1, 'rows' => 1]],
        ['id' => 'zoom_fit', 'kind' => 'field', 'category' => 'view', 'labelKey' => 'shortcut.zoom_fit', 'icon' => 'zoom_fit', 'templateId' => 'field-zoom-fit', 'gridSpan' => ['cols' => 4, 'rows' => 1]],
    ];
}
