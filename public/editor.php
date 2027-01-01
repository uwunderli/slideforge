<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/includes/element_icons.php';
Auth::requireLogin();
$me = Auth::currentUser();

$id = $_GET['id'] ?? '';
sf_kopie_weg_umleiten((string)$id);
// FileForge-Dateien: Recht kommt aus FileForge (alle 5 Min. neu gefragt), sonst aus der Präsentation
$perm = Presentation::exists($id) ? Workspace::recheck($id, (string)$me['id']) : null;
if (!$perm) {
    http_response_code(403);
    die('Du hast keinen Zugriff auf diese Präsentation.');
}
$canEdit = in_array($perm, ['owner', 'edit'], true);
$meta = Presentation::getMeta($id);

if (Mobile::isMobileClient()) {
    $pageTitle = t('mobile.editor_unavailable_title');
    $bodyClass = 'mobile-blocked';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="mobile-blocked-page">
      <h1><?= h(t('mobile.editor_unavailable_title')) ?></h1>
      <p><?= h(t('mobile.editor_unavailable_body')) ?></p>
      <p style="margin-top:1.5rem;">
        <a href="index.php" class="button hub-btn hub-btn--primary"><?= h(t('mobile.back_dashboard')) ?></a>
      </p>
    </div>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    csrf_check();
    if (($_POST['action'] ?? '') === 'resize') {
        $baseUpdates = [
            'width' => max(100, (int)$_POST['width']),
            'height' => max(100, (int)$_POST['height']),
            'title' => trim($_POST['title']) !== '' ? trim($_POST['title']) : $meta['title'],
            'safe_margin' => max(0, (int)($_POST['safe_margin'] ?? 100)),
        ];
        if (!empty($meta['is_template'])) {
            Presentation::updateMeta($id, $baseUpdates);
        } else {
            Presentation::updateMeta($id, array_merge($baseUpdates, [
                'presentation_duration' => max(1, (int)($_POST['presentation_duration'] ?? 30)),
                'layout_set_id' => trim((string)($_POST['layout_set_id'] ?? '')),
            ]));
        }
        redirect('editor.php?id=' . urlencode($id));
        exit;
    }
}

$isTemplateMode = !empty($meta['is_template']);
$isLayoutSetMode = $isTemplateMode && !empty($meta['is_layout_set']);


if (!isset($meta['safe_margin'])) {
    $meta['safe_margin'] = 100; // ältere Präsentationen (von vor dieser Funktion) haben das Feld noch nicht gespeichert
}

[$mineLayoutSets, $sharedLayoutSets] = $isTemplateMode ? [[], []] : LayoutSet::listForUser($me['id']);
$editorLayoutSets = array_merge($mineLayoutSets, $sharedLayoutSets);

$logosImporterEnabled = Auth::logosImporterEnabled($me);

$elementLabelRoles = array_values(array_unique(array_merge(
    LayoutSet::STANDARD_ELEMENT_ROLES,
    LayoutSet::LOGOS_ZONE_ROLES,
    ['scripture_ref', 'scripture_verse'],
)));
$elementIconHtml = [];
foreach ($elementLabelRoles as $r) {
    $elementIconHtml[$r] = sf_element_icon($r);
}

$assignedLayoutSetId = trim((string)($meta['layout_set_id'] ?? ''));
$hasLayoutSet = $isLayoutSetMode
    || ($assignedLayoutSetId !== '' && LayoutSet::isLayoutSet($assignedLayoutSetId));

$linkedLayoutSetMeta = $isLayoutSetMode
    ? $meta
    : (($assignedLayoutSetId !== '' && LayoutSet::isLayoutSet($assignedLayoutSetId))
        ? (Presentation::getMeta($assignedLayoutSetId) ?? [])
        : null);
$designSetId = Design::setIdFor($id);
$elementTextLinks = $linkedLayoutSetMeta !== null
    ? LayoutSet::elementTextLinks($linkedLayoutSetMeta)
    : ElementLink::map();
if ($designSetId !== null) {   // 4.42.0: Rolle → Stil aus den Elementen des Set-Designs
    foreach (Design::forSet($designSetId)['elements'] as $designElement) {
        if ($designElement['role'] !== '' && !isset($elementTextLinksSeen[$designElement['role']])) {
            $elementTextLinksSeen[$designElement['role']] = true;
            $elementTextLinks[$designElement['role']] = $designElement['styleId'] !== '' ? $designElement['styleId'] : null;
        }
    }
}

/* 4.54.0 (Urs 17.12.2026: «Wieder mal die feste Liste im Code!»): Set-Platzhalter = Folienelemente aus dem Design des Sets (Name und Kennung, wie auf der Design-Seite
   gepflegt). Nur ein Set ohne Folienelemente fällt auf die eingebauten Rollen zurück. Namen aus dem Design gelten vor den eingebauten. */
$placeholderRoles = $elementLabelRoles;
$roleLabels = array_combine($elementLabelRoles, array_map(fn($r) => t('logos.role_' . $r), $elementLabelRoles));
if ($designSetId !== null) {
    $designRoles = [];
    foreach (Design::forSet($designSetId)['elements'] as $designElement) {
        $dr = (string)($designElement['role'] ?? '');
        if ($dr !== '' && !isset($designRoles[$dr])) {
            $designRoles[$dr] = trim((string)($designElement['name'] ?? '')) !== '' ? (string)$designElement['name'] : $dr;
        }
    }
    if ($designRoles !== []) {
        $placeholderRoles = array_keys($designRoles);
        $roleLabels = $designRoles + $roleLabels;
    }
}

$elementLinkRoles = array_values(array_unique(array_merge(
    LayoutSet::STANDARD_ELEMENT_ROLES,
    $logosImporterEnabled ? LayoutSet::LOGOS_ZONE_ROLES : [],
)));

$masterSlideReturnId = trim((string)($_GET['return'] ?? ''));
$masterSlideReturnSlide = max(0, (int)($_GET['return_slide'] ?? 0));
$showMasterSlideNav = false;
$masterSlideNavActive = false;
$masterSlideSetId = '';
if ($isLayoutSetMode) {
    $returnPerm = $masterSlideReturnId !== '' ? Presentation::checkPermission($masterSlideReturnId, $me['id']) : null;
    $returnMeta = $masterSlideReturnId !== '' ? Presentation::getMeta($masterSlideReturnId) : null;
    if ($returnMeta && $returnPerm && in_array($returnPerm, ['owner', 'edit'], true)
        && empty($returnMeta['is_template'])
        && trim((string)($returnMeta['layout_set_id'] ?? '')) === $id) {
        $showMasterSlideNav = true;
        $masterSlideNavActive = true;
        $masterSlideSetId = $id;
    }
} elseif ($canEdit && !$isTemplateMode && $assignedLayoutSetId !== '' && LayoutSet::isLayoutSet($assignedLayoutSetId)
    && Presentation::canUseTemplate($assignedLayoutSetId, $me['id'])) {
    $showMasterSlideNav = true;
    $masterSlideSetId = $assignedLayoutSetId;
}

$canImportSlideToSet = !$isTemplateMode && $assignedLayoutSetId !== ''
    && LayoutSet::isLayoutSet($assignedLayoutSetId)
    && $linkedLayoutSetMeta !== null
    && (($linkedLayoutSetMeta['owner_id'] ?? '') === $me['id'] || Auth::isAdmin());

$ribbonContext = RibbonLayout::buildContext([
    'canEdit' => $canEdit,
    'isTemplateMode' => $isTemplateMode,
    'isLayoutSetMode' => $isLayoutSetMode,
    'masterSlideEditing' => $masterSlideNavActive,
    'spellcheckEnabled' => Config::languageToolEnabled(),
    'showMasterSlideNav' => $showMasterSlideNav,
    /* Bei Masterfolie-Bearbeitung: Owner der Ausgangspräsentation, damit Teilen sichtbar bleibt (disabled). */
    'isOwner' => $masterSlideNavActive ? (($returnPerm ?? '') === 'owner') : ($perm === 'owner'),
    'ffFile' => Workspace::forPresentation($id) !== null,
]);
$ribbonUserLayout = $canEdit ? RibbonLayout::getLayout($me['id'], $ribbonContext) : null;

$bootstrap = [
    'id' => $id,
    'meta' => $meta,
    'permission' => $perm,
    'canEdit' => $canEdit,
    'csrfToken' => csrf_token(),
    'brandColors' => Config::brandColors(),
    'fontFamilies' => FontLibrary::allFamilies(),
    'fontHubFamilies' => FontLibrary::hubFamilyNames(),   // 3.9.10: Markierung «Hub» in der Schriftwahl (SfFontSelect)
    'fontRecentUser' => (string)($me['id'] ?? ''),
    'dfWoerter' => Datenfeld::woerter(),   // 4.16.0: Wörter für {wann}/{datum} der Datenfeld-Quelle «termin» (Einstellungen › Allgemein)
    'textTemplates' => $designSetId !== null ? Design::resolvedStyles($designSetId) : TextTemplate::listAll(),   // 4.42.0: Stile aus dem Design des Sets
    'designPalette' => $designSetId !== null ? Design::palette($designSetId) : [],
    'designSetId' => (string)$designSetId,
    'designStyleFields' => Design::STYLE_FIELDS,   // 4.42.1: dieselbe Feldliste wie applyStyle (PHP) für den Vergleich in linkedStyleId
    'templateMode' => $isTemplateMode,
    'layoutSetMode' => $isLayoutSetMode,
    'masterSlideEditing' => $masterSlideNavActive,
    'hasLayoutSet' => $hasLayoutSet,
    'canImportSlideToSet' => $canImportSlideToSet,
    'importLayoutSetId' => $canImportSlideToSet ? $assignedLayoutSetId : '',
    'logosImporterEnabled' => $logosImporterEnabled,
    'logosImportedRoles' => LayoutSet::LOGOS_IMPORTED_ROLES,
    'logosExtraRoles' => LayoutSet::LOGOS_ZONE_ROLES,
    'logosZonesAccordionOpen' => Auth::logosZonesAccordionOpen($me),
    'editorGridThumbMin' => Auth::editorGridThumbMin($me),
    'editorUi' => Auth::getEditorUi($me),
    'logosRoles' => LayoutSet::LOGOS_ROLES,
    'logosNotesOrder' => $isLayoutSetMode ? LayoutSet::notesOrder($meta) : [],
    'elementZones' => $isLayoutSetMode ? LayoutSet::elementZones($meta) : [],
    'logosImportSettings' => $isLayoutSetMode ? LayoutSet::logosImportSettings($meta) : LayoutSet::DEFAULT_LOGOS_IMPORT_SETTINGS,
    'logosLayoutMap' => $linkedLayoutSetMeta ? LayoutSet::layoutMap($linkedLayoutSetMeta) : [],
    'logosLayoutSlideIds' => $linkedLayoutSetMeta ? LayoutSet::layoutSlideIdMap($linkedLayoutSetMeta) : [],
    'elementTextLinks' => $elementTextLinks,
    'elementLinkRoles' => $elementLinkRoles,
    'standardElementRoles' => LayoutSet::STANDARD_ELEMENT_ROLES,
    'logosElementLinkRoles' => $logosImporterEnabled
        ? LayoutSet::LOGOS_ZONE_ROLES
        : [],
    'elementZoneKeys' => LayoutSet::ELEMENT_ZONE_UI_KEYS,
    'elementIconHtml' => $elementIconHtml,
    'logosBadgeHtml' => sf_logos_badge(),
    'logosRoleLabels' => $roleLabels,
    'logosPlaceholderRoles' => $placeholderRoles,
    'i18n' => [
        'loading' => t('template_modal.loading'),
        'saved' => t('editor.saved'),
        'exportPreparing' => t('export.preparing'),
        'exportStarted' => t('export.started'),
        'exportFailed' => t('export.job_failed'),
        'logosInsertEmpty' => t('elements.logos_insert_empty'),
        'error' => t('template_modal.error'),
        'layoutSetMissing' => t('template_modal.layout_set_missing'),
        'empty' => t('template_modal.empty'),
        'own' => t('template_modal.own'),
        'shared' => t('template_modal.shared'),
        'apply' => t('template_modal.apply'),
        'propsEmpty' => t('props.empty'),
        'layersTitle' => t('props.layers_title'),
        'objectsTitle' => t('props.objects_title'),
        'settingsTemplates' => t('editor.settings_templates'),
        'mediaTitle' => t('editor.tab_media'),
        'fromUrlTitle' => t('fromurl.dialog_title'),
        'fromUrlMessage' => t('fromurl.dialog_message'),
        'fromUrlPlaceholder' => t('fromurl.placeholder'),
        'fromUrlFailed' => t('fromurl.error_generic'),
        'qrTitle' => t('qr.dialog_title'),
        'qrMessage' => t('qr.dialog_message'),
        'qrPlaceholder' => t('qr.placeholder'),
        'qrFailed' => t('qr.error_generic'),
        'bibleTitle' => t('bible.dialog_title'),
        'bibleTranslation' => t('bible.translation'),
        'bibleReference' => t('bible.reference'),
        'biblePlaceholder' => t('bible.placeholder'),
        'bibleVerseNumbers' => t('bible.verse_numbers'),
        'bibleShowRef' => t('bible.show_ref'),
        'biblePreview' => t('bible.preview'),
        'bibleInsert' => t('bible.insert'),
        'bibleCancel' => t('common.cancel'),
        'bibleNone' => t('bible.none'),
        'bibleLoading' => t('bible.loading'),
        'bibleFailed' => t('bible.error_generic'),
        'bibleHint' => t('bible.hint'),
        'textFieldDefault' => t('shape.text_field'),
        'tableHeaderCell' => t('table.header_cell'),
        'tableSizeHint' => t('table.size_hint'),
        'tableRowAdd' => t('table.row_add'),
        'tableRowDel' => t('table.row_del'),
        'tableColAdd' => t('table.col_add'),
        'tableColDel' => t('table.col_del'),
        'tableHeaderRow' => t('table.header_row'),
        'tableFontSize' => t('table.font_size'),
        'tableTextColor' => t('table.text_color'),
        'tableBorderColor' => t('table.border_color'),
        'tableBorderWidth' => t('table.border_width'),
        'tableEditHint' => t('table.edit_hint'),
        'tableSectionText' => t('table.section_text'),
        'tableSectionHeader' => t('table.section_header'),
        'tableSectionStripes' => t('table.section_stripes'),
        'tableSectionBorder' => t('table.section_border'),
        'tableHeaderColor' => t('table.header_color'),
        'tableHeaderFill' => t('table.header_fill'),
        'tableFillStrength' => t('table.fill_strength'),
        'tableStripeRows' => t('table.stripe_rows'),
        'tableStripeColor' => t('table.stripe_color'),
        'tableColDragHint' => t('table.col_drag_hint'),
        'templatePickerHint' => t('editor.template_picker_hint'),
        'layersEmpty' => t('props.layers_empty'),
        'layersHint' => t('props.layers_hint'),
        'layersDrag' => t('props.layers_drag'),
        'tabFormat' => t('props.tab_format'),
        'tabForm' => t('props.tab_form'),
        'tabPosition' => t('props.tab_position'),
        'tabEffect' => t('props.tab_effect'),
        'sideTabTemplates' => t('props.side_tab_templates'),
        'sideTabFormat' => t('props.side_tab_format'),
        'sideTabPosition' => t('props.side_tab_position'),
        'sideTabEffects' => t('props.side_tab_effects'),
        'sideTabSpell' => t('props.side_tab_spell'),
        'sideTabMedia' => t('props.side_tab_media'),
        'sidePosLayout' => t('props.side_pos_layout'),
        'sidePosLayers' => t('props.side_pos_layers'),
        'sideTemplatesEmpty' => t('props.side_templates_empty'),
        'positionAlign' => t('ribbon.group_position_align'),
        'positionSize' => t('ribbon.group_position_size'),
        'positionLayer' => t('ribbon.group_position_layer'),
        'positionTransfer' => t('ribbon.group_position_transfer'),
        'align' => t('props.align'),
        'typeShape' => t('props.type_shape'),
        'typeText' => t('props.type_text'),
        'typeEllipse' => t('props.type_ellipse'),
        'typeRect' => t('props.type_rect'),
        'typeTable' => t('props.type_table'),
        'typeTimeline' => t('timeline.type'),
        /* Webseite (4.13.0): Schlüssel webseite.* → camelCase (grund_xfo_deny → grundXfoDeny). */
        'ws' => (static function (): array {
            $o = [];
            foreach (['type', 'url', 'pruefen', 'prueft', 'vorschau', 'zoom', 'ausschnitt_x', 'ausschnitt_y', 'takt', 'interaktiv', 'formulare', 'popups', 'hinweis', 'kein_url', 'state_ja', 'state_nein', 'state_unbekannt', 'state_offen', 'grund_xfo_deny', 'grund_xfo_sameorigin', 'grund_csp_none', 'grund_csp_self', 'grund_csp_liste', 'grund_gemischt', 'grund_gesperrt', 'grund_ungueltig', 'grund_nicht_erreichbar', 'grund_zu_viele_weiterleitungen', 'grund_http_status', 'grund_zu_gross'] as $k) {
                $o[lcfirst(str_replace('_', '', ucwords($k, '_')))] = t('webseite.' . $k);
            }
            return $o;
        })(),
        'typeKalender' => t('shape.kalender'),
        'typeDatenfeld' => t('shape.datenfeld'),
        'tl' => (static function (): array {
            $o = [];
            foreach (['tab', 'open', 'open_hint', 'events', 'label', 'label_hint', 'sub', 'title', 'text', 'category', 'side', 'side_auto', 'side_top', 'side_bottom',
                'move_up', 'move_down', 'remove', 'drag', 'add', 'add_hint', 'empty', 'hint', 'sample_title', 'sample_text', 'sample_cat1', 'sample_cat2',
                'look', 'categories', 'cat_name', 'cat_color', 'cat_remove', 'cat_add', 'cat_add_hint', 'legend', 'bubble', 'shape', 'shape_rect', 'shape_round',
                'shape_pill', 'shape_speech', 'border_width', 'radius', 'radius_hint', 'border_dash', 'dash_solid', 'dash_dashed', 'dash_dotted', 'fill_alpha',
                'axis', 'axis_color', 'axis_width', 'axis_dot', 'axis_arrow', 'fonts', 'font_label', 'font_title', 'font_text', 'label_color', 'text_color'] as $k) {
                $o[lcfirst(str_replace('_', '', ucwords($k, '_')))] = t('timeline.' . $k);
            }
            return $o;
        })(),        'typeImage' => t('props.type_image'),
        'typeVideo' => t('props.type_video'),
        'typeAudio' => t('props.type_audio'),
        'text' => t('props.text'),
        'bold' => t('props.bold'),
        'italic' => t('props.italic'),
        'underline' => t('props.underline'),
        'strikethrough' => t('props.strikethrough'),
        'uppercase' => t('props.uppercase'),
        'smallcaps' => t('props.smallcaps'),
        'font' => t('props.font'),
        'size' => t('props.size'),
        'lineHeight' => t('props.line_height'),
        'letterSpacing' => t('props.letter_spacing'),
        'format' => t('props.format'),
        'uppercaseHint' => t('props.uppercase_hint'),
        'color' => t('props.color'),
        'align' => t('props.align'),
        'opacity' => t('props.opacity'),
        'lineColor' => t('props.line_color'),
        'lineWidth' => t('props.line_width'),
        'bracketStyle' => t('props.bracket_style'),
        'fillSolid' => t('props.fill_solid'),
        'fillGradient' => t('props.fill_gradient'),
        'color1' => t('props.color1'),
        'color2' => t('props.color2'),
        'angle' => t('props.angle'),
        'fillColor' => t('props.fill_color'),
        'fillNone' => t('props.fill_none'),
        'fillNoneHint' => t('props.fill_none_hint'),
        'borderColor' => t('props.border_color'),
        'iconColor' => t('props.icon_color'),
        'borderWidth' => t('props.border_width'),
        'starPoints' => t('props.star_points'),
        'starPointsLabel' => t('props.star_points_short'),
        'arrowStyle' => t('props.arrow_style'),
        'bubbleStyle' => t('props.bubble_style'),
        'replaceImage' => t('props.replace_image'),
        'removeBackground' => t('props.remove_background'),
        'removeBackgroundHint' => t('props.remove_background_hint'),
        'removeBackgroundWorking' => t('props.remove_background_working'),
        'removeBackgroundFailed' => t('props.remove_background_failed'),
        'replaceVideo' => t('props.replace_video'),
        'replaceAudio' => t('props.replace_audio'),
        'mediaPlaceholderHint' => t('props.media_placeholder_hint'),
        'mediaVideo' => t('props.media_video'),
        'mediaAudio' => t('props.media_audio'),
        /* Bildfilter im Reiter Medien › Bearbeiten (4.9.0) */
        'bf_sub_edit' => t('media_edit.sub_edit'),
        'bf_hint' => t('media_edit.hint'),
        'bf_target_image' => t('media_edit.target_image'),
        'bf_target_bg' => t('media_edit.target_bg'),
        'bf_quick' => t('media_edit.quick'),
        'bf_q_keiner' => t('media_edit.q_keiner'),
        'bf_q_schwarzweiss' => t('media_edit.q_schwarzweiss'),
        'bf_q_sepia' => t('media_edit.q_sepia'),
        'bf_q_warm' => t('media_edit.q_warm'),
        'bf_q_kalt' => t('media_edit.q_kalt'),
        'bf_q_verblasst' => t('media_edit.q_verblasst'),
        'bf_brightness' => t('media_edit.brightness'),
        'bf_contrast' => t('media_edit.contrast'),
        'bf_saturation' => t('media_edit.saturation'),
        'bf_blur' => t('media_edit.blur'),
        'bf_overlay' => t('media_edit.overlay'),
        'bf_overlay_color' => t('media_edit.overlay_color'),
        'bf_overlay_opacity' => t('media_edit.overlay_opacity'),
        'bf_reset' => t('media_edit.reset'),
        'bf_copy' => t('media_edit.copy'),
        'bf_paste' => t('media_edit.paste'),
        'bf_note' => t('media_edit.note'),
        /* 4.21.0: Hintergrund-Video vorbereiten */
        'vorb_bereit' => t('vorb.ready'),
        'vorb_offen' => t('vorb.on_save'),
        'vorb_wartet' => t('vorb.waiting'),
        'vorb_laeuft' => t('vorb.running'),
        'vorb_fehler' => t('vorb.failed'),
        'vorb_weiter' => t('vorb.retry'),
        'vorb_neu' => t('vorb.redo'),
        /* 4.9.3: Unterreiter Bild | Hintergrund, Vorschau, Bild-Stil */
        'bf_hint_bild' => t('media_edit.hint_bild'),
        'bf_hint_bg' => t('media_edit.hint_bg'),
        'bf_bg_open' => t('media_edit.bg_open'),
        'bf_bg_open_video' => t('media_edit.bg_open_video'),
        'bf_replace' => t('media_edit.replace'),
        'bf_flip_h' => t('media_edit.flip_h'),   // 4.20.0
        'bf_flip_v' => t('media_edit.flip_v'),
        'bf_remove' => t('bg.remove'),
        'bf_target_bg_n' => t('media_edit.target_bg_n'),
        'bs_title' => t('media_edit.style'),
        'bs_keiner' => t('media_edit.s_keiner'),
        'bs_schatten' => t('media_edit.s_schatten'),
        'bs_kontur' => t('media_edit.s_kontur'),
        'bs_leuchten' => t('media_edit.s_leuchten'),
        'bs_f_farbe' => t('media_edit.s_farbe'),
        'bs_f_abstand' => t('media_edit.s_abstand'),
        'bs_f_richtung' => t('media_edit.s_richtung'),
        'bs_f_unschaerfe' => t('media_edit.s_unschaerfe'),
        'bs_f_deckkraft' => t('media_edit.s_deckkraft'),
        'bs_f_staerke' => t('media_edit.s_staerke'),
        'bs_copy' => t('media_edit.style_copy'),
        'bs_paste' => t('media_edit.style_paste'),
        'bs_note' => t('media_edit.style_note'),
        'bf_save_new' => t('media_edit.save_new'),
        'bf_saving' => t('media_edit.saving'),
        'bf_saved' => t('media_edit.saved'),
        'bf_use' => t('media_edit.use'),
        'bf_tainted' => t('media_edit.tainted'),
        'bf_save_failed' => t('media_edit.save_failed'),
        'fmt_text_hint' => t('props.format_text_hint'),
        'bf_save_note' => t('media_edit.save_note'),
        'ha_title' => t('media_edit.ha_title'),
        'ha_zoom' => t('media_edit.ha_zoom'),
        'ha_center' => t('media_edit.ha_center'),
        'ha_copy' => t('media_edit.ha_copy'),
        'ha_paste' => t('media_edit.ha_paste'),
        'ha_on_stage' => t('media_edit.ha_on_stage'),
        'ha_apply_selected' => t('media_edit.ha_apply_selected'),
        'ha_note' => t('media_edit.ha_note'),
        'ha_frame_aria' => t('media_edit.ha_frame_aria'),
        'ha_stage_aria' => t('media_edit.ha_stage_aria'),
        'ha_stage_hint' => t('media_edit.ha_stage_hint'),
        'ha_done' => t('media_edit.ha_done'),
        'bf_target_video' => t('media_edit.target_video'),
        'vid_still_failed' => t('media_edit.vid_still_failed'),
        'vid_no_picture' => t('media_edit.vid_no_picture'),
        'vid_stage_aria' => t('media_edit.vid_stage_aria'),
        'vz_title' => t('video.timeline'),
        'vz_position' => t('video.position'),
        'vz_play' => t('video.play'),
        'vz_pause' => t('video.pause'),
        'vz_in' => t('video.in'),
        'vz_out' => t('video.out'),
        'vz_in_here' => t('video.in_here'),
        'vz_out_here' => t('video.out_here'),
        'vz_reset' => t('video.reset'),
        'vz_tempo' => t('video.tempo'),
        'vz_tempo_free' => t('video.tempo_free'),
        'vz_pick_position' => t('video.pick_position'),
        'vz_out_before_in' => t('video.out_before_in'),
        'vz_load_failed' => t('video.load_failed'),
        'hg_multi_done' => t('media_edit.hg_multi_done'),
        'playTrigger' => t('props.play_trigger'),
        'playDelay' => t('props.play_delay'),
        'hideControls' => t('props.hide_controls'),
        'loop' => t('props.loop'),
        'vorhoerenPos' => t('props.preview_position'),
        'vorhoeren' => t('props.preview_listen'),
        'keepPlaying' => t('props.keep_playing'),
        'keepPlayingHint' => t('props.keep_playing_hint'),
        'duplicate' => t('props.duplicate'),
        'copy' => t('props.copy'),
        'cut' => t('props.cut'),
        'group' => t('editor.group'),
        'ungroup' => t('editor.ungroup'),
        'typeGroup' => t('props.type_group'),
        'groupChildCount' => t('props.group_child_count'),
        'multiSelect' => t('editor.multi_select'),
        'applyTextStyle' => t('props.apply_text_style'),
        'templateStyleSample' => t('ribbon.template_style_sample'),
        'templateNone' => t('ribbon.template_none'),
        'groupEdit' => t('props.group_edit'),
        'groupFormat' => t('props.group_format'),
        'groupFont' => t('props.group_font'),
        'groupColors' => t('props.group_colors'),
        'groupTemplates' => t('props.group_templates'),
        'templatesEmpty' => t('props.templates_empty'),
        'setPlaceholderRole' => t('props.set_placeholder_role'),
        'setPlaceholderNone' => t('props.set_placeholder_none'),
        'setPlaceholderHint' => t('props.set_placeholder_hint'),
        'setPlaceholderRefresh' => t('props.set_placeholder_refresh'),
        'setPlaceholderRefreshNone' => t('props.set_placeholder_refresh_none'),
        'setPlaceholderRefreshHint' => t('props.set_placeholder_refresh_hint'),
        'setPlaceholderRefreshNoSet' => t('props.set_placeholder_refresh_no_set'),
        'setPlaceholderRefreshNoLayout' => t('props.set_placeholder_refresh_no_layout'),
        'elementLinksConfigure' => t('elements.configure_element_links'),
        'elementLinksModalTitle' => t('elements.element_links_modal_title'),
        'elementLinksModalDesc' => t('elements.element_links_modal_desc'),
        'elementLinksColStandard' => t('elements.standard_heading'),
        'elementLinksColStandardDesc' => t('elements.element_links_col_standard_desc'),
        'elementLinksColLogos' => t('elements.logos_zones_heading'),
        'elementLinksTabStandard' => t('elements.element_links_tab_standard'),
        'elementLinksTabLogos' => t('elements.element_links_tab_logos'),
        'elementLinksTabAssignments' => t('elements.element_links_tab_assignments'),
        'elementLinksTabLogosImport' => t('elements.element_links_tab_logos_import'),
        'logosImportH1Opener' => t('elements.logos_import_h1_opener'),
        'logosImportH1Separate' => t('elements.logos_import_h1_separate'),
        'logosImportH1Combine' => t('elements.logos_import_h1_combine'),
        'logosImportScriptureHeading' => t('elements.logos_import_scripture_heading'),
        'logosImportScriptureSeparate' => t('elements.logos_import_scripture_separate'),
        'logosImportScriptureCombineFit' => t('elements.logos_import_scripture_combine_fit'),
        'logosImportScriptureCombineAlways' => t('elements.logos_import_scripture_combine_always'),
        'logosImportListGrouping' => t('elements.logos_import_list_grouping'),
        'logosImportTextMaxChars' => t('elements.logos_import_text_max_chars'),
        'logosImportListUnlimited' => t('elements.logos_import_list_unlimited'),
        'logosImportListLayout' => t('elements.logos_import_list_layout'),
        'elementLinksColLogosElements' => t('elements.element_links_col_logos_elements'),
        'elementLinksColLogosMapping' => t('elements.element_links_col_logos_mapping'),
        'elementLinksColLogosDesc' => t('elements.element_links_col_logos_desc'),
        'elementLinksZonesTitle' => t('elements.logos_zones_heading'),
        'elementLinksZonesDesc' => t('elements.logos_zones_desc'),
        'elementLinksZonesHelpBtn' => t('elements.logos_zones_help_btn'),
        'zoneSlides' => t('elements.zone_slides'),
        'zoneFooter' => t('elements.zone_footer'),
        'zoneCustom' => t('elements.zone_custom'),
        'zoneUnused' => t('elements.zone_unused'),
        'elementLinksSaved' => t('elements.element_links_saved'),
        'elementLinkNone' => t('tpl.element_link_none'),
        'elementLinkElement' => t('tpl.sermon_element'),
        'elementLinkTextTemplate' => t('tpl.sermon_text_template'),
        'playTriggerHint' => t('props.play_trigger_hint'),
        'alignToSlide' => t('props.align_to_slide'),
        'alignClickHint' => t('props.align_click_hint'),
        'alTop' => t('props.top'),
        'alLeft' => t('props.left'),
        'alHCenter' => t('props.hcenter'),
        'alVCenter' => t('props.vcenter'),
        'alBottom' => t('props.bottom'),
        'alRight' => t('props.right'),
        'advanced' => t('props.advanced'),
        'width' => t('props.width'),
        'height' => t('props.height'),
        'aspectLock' => t('props.aspect_lock'),
        'rotation' => t('props.rotation'),
        'rotationShort' => t('props.rotation_short'),
        'layerUp' => t('props.layer_up'),
        'layerDown' => t('props.layer_down'),
        'layerFront' => t('props.layer_front'),
        'layerBack' => t('props.layer_back'),
        'effect' => t('props.effect'),
        'animOrder' => t('props.anim_order'),
        'animDuration' => t('props.anim_duration'),
        'animAutostart' => t('props.anim_autostart'),
        'animHint' => t('props.anim_hint'),
        'animIn' => t('props.anim_in'),
        'animOut' => t('props.anim_out'),
        'animStep' => t('props.anim_step'),
        'animStepShort' => t('props.anim_step_short'),
        'fxOrder' => t('props.fx_order'),
        'fxText' => t('props.fx_text'),
        'taImReiterText' => t('props.ta_im_reiter_text'),
        'fxPickObject' => t('props.fx_pick_object'),
        'fxPickObjectHint' => t('props.fx_pick_object_hint'),
        'gradAlpha' => t('props.grad_alpha'),
        'gradPos' => t('props.grad_pos'),
        'gradPosHint' => t('props.grad_pos_hint'),
        'gradRemove' => t('props.grad_remove'),
        'gradColorN' => t('props.grad_color_n'),
        'arrowHead' => t('props.arrow_head'),
        'arrowShaft' => t('props.arrow_shaft'),
        'animPlay' => t('props.anim_play'),
        'animPlayHint' => t('props.anim_play_hint'),
        'animPlayOne' => t('props.anim_play_one'),
        'fxAutoPlay' => t('props.fx_auto_play'),
        'taPreview' => t('props.ta_preview'),
        'taPreviewPlay' => t('props.ta_preview_play'),
        'animPlayStep' => t('props.anim_play_step'),
        'animPlayStatus' => t('props.anim_play_status'),
        'animPlayHelp' => t('props.anim_play_help'),
        'animPlayClose' => t('props.anim_play_close'),
        'animPlayLoading' => t('props.anim_play_loading'),
        'animPlayError' => t('props.anim_play_error'),
        'textAnim' => t('props.text_anim'),
        'textStil' => ['stil' => t('props.ts_stil'), 'farbe' => t('props.ts_farbe'), 'farbe2' => t('props.ts_farbe2'),
            'abstand' => t('props.ts_abstand'), 'richtung' => t('props.ts_richtung'), 'unschaerfe' => t('props.ts_unschaerfe'),
            'deckkraft' => t('props.ts_deckkraft'), 'staerke' => t('props.ts_staerke'), 'intensitaet' => t('props.ts_intensitaet'),
            'rundung' => t('props.ts_rundung'), 'wieSchrift' => t('props.ts_wie_schrift'), 'kurve' => t('props.ts_kurve'), 'kopieren' => t('props.ts_copy'), 'einfuegen' => t('props.ts_paste'),
            'kruemmung' => t('props.ts_kruemmung'), 'kurveHint' => t('props.ts_kurve_hint'),
            'art' => ['keiner' => t('opt.ts_keiner'), 'schatten' => t('opt.ts_schatten'), 'anheben' => t('opt.ts_anheben'), 'hohl' => t('opt.ts_hohl'),
                'kontur' => t('opt.ts_kontur'), 'spleissen' => t('opt.ts_spleissen'), 'echo' => t('opt.ts_echo'), 'glitch' => t('opt.ts_glitch'),
                'neon' => t('opt.ts_neon'), 'hintergrund' => t('opt.ts_hintergrund')]],
        'taEffekt' => ['schreibmaschine' => t('opt.ta_schreibmaschine'), 'aufstieg' => t('opt.ta_aufstieg'), 'verschiebung' => t('opt.ta_verschiebung'),
            'unschaerfe' => t('opt.ta_unschaerfe'), 'aufploppen' => t('opt.ta_aufploppen'), 'huepfen' => t('opt.ta_huepfen'), 'stampfen' => t('opt.ta_stampfen'),
            'rollen' => t('opt.ta_rollen'), 'wischen' => t('opt.ta_wischen'), 'zusammenfuehren' => t('opt.ta_zusammenfuehren'), 'flackern' => t('opt.ta_flackern')],
        'taBetonung' => t('props.ta_betonung'),
        'taBetonungOpt' => ['keine' => t('opt.ta_b_keine'), 'pulsieren' => t('opt.ta_b_pulsieren'), 'wackeln' => t('opt.ta_b_wackeln'), 'atmen' => t('opt.ta_b_atmen')],
        'taBetonungHint' => t('props.ta_betonung_hint'),
        'taStart' => t('props.ta_start'),
        'taStartOpt' => ['klick' => t('opt.ta_s_klick'), 'mit' => t('opt.ta_s_mit'), 'nach' => t('opt.ta_s_nach')],
        'taVerzoegerung' => t('props.ta_verzoegerung'),
        'taUmkehren' => t('props.ta_umkehren'),
        'taWann' => t('props.ta_wann'),
        'taWannOpt' => ['beide' => t('opt.ta_beide'), 'anfang' => t('opt.ta_anfang'), 'ende' => t('opt.ta_ende')],
        'taEinheit' => t('props.ta_einheit'),
        'taEinheitOpt' => ['zeichen' => t('opt.ta_zeichen'), 'wort' => t('opt.ta_wort'), 'zeile' => t('opt.ta_zeile')],
        'taRichtung' => t('props.ta_richtung'),
        'taRichtungOpt' => ['hoch' => t('opt.ta_hoch'), 'runter' => t('opt.ta_runter'), 'rechts' => t('opt.ta_rechts'), 'links' => t('opt.ta_links')],
        'taTempo' => t('props.ta_tempo'),
        'taEndeHint' => t('props.ta_ende_hint'),
        'taEndeDauerHint' => t('props.ta_ende_dauer_hint'),
        'taDauer' => t('props.ta_dauer'),
        'taDauerHint' => t('props.ta_dauer_hint'),
        'animWithPrev' => t('props.anim_with_prev'),
        'animWithPrevHint' => t('props.anim_with_prev_hint'),
        'animAfterPrev' => t('props.anim_after_prev'),
        'animAfterPrevHint' => t('props.anim_after_prev_hint'),
        'exitEffect' => t('props.exit_effect'),
        'exitHint' => t('props.exit_hint'),
        'optExit' => [
            'none' => t('opt.exit_none'), 'fade' => t('opt.exit_fade'), 'up' => t('opt.exit_up'), 'down' => t('opt.exit_down'),
            'left' => t('opt.exit_left'), 'right' => t('opt.exit_right'), 'shrink' => t('opt.exit_shrink'), 'grow' => t('opt.exit_grow'),
        ],
        'effectsClear' => t('props.effects_clear'),
        'effectsClearHint' => t('props.effects_clear_hint'),
        'effectsClearNone' => t('props.effects_clear_none'),
        'effectsClearConfirm' => t('props.effects_clear_confirm'),
        'effectsClearDone' => t('props.effects_clear_done'),
        'effectsListDrag' => t('props.effects_list_drag'),
        'effectsListHint' => t('props.effects_list_hint'),
        'effectsRowDelete' => t('props.effects_row_delete'),        'animPerLine' => t('props.anim_per_line'),
        'animPerLineHint' => t('props.anim_per_line_hint'),
        'positionCopy' => t('props.position_copy'),
        'positionPaste' => t('props.position_paste'),
        'positionCopyShort' => t('ribbon.position_copy_short'),
        'positionPasteShort' => t('ribbon.position_paste_short'),
        'alVCenterShort' => t('ribbon.align_v_short'),
        'alHCenterShort' => t('ribbon.align_h_short'),
        'layerUpShort' => t('ribbon.layer_up_short'),
        'layerDownShort' => t('ribbon.layer_down_short'),
        'layerFrontShort' => t('ribbon.layer_front_short'),
        'layerBackShort' => t('ribbon.layer_back_short'),
        'animationCopy' => t('props.animation_copy'),
        'animationPaste' => t('props.animation_paste'),
        'propsCopied' => t('props.copied'),
        'formatCopied' => t('format.copied'),
        'formatApplied' => t('format.applied'),
        'formatNoSource' => t('format.no_source'),
        'formatNothing' => t('format.nothing'),
        'formatPainterHint' => t('format.hint_once'),
        'formatPainterHoldHint' => t('format.hint_hold'),
        'deleteObject' => t('props.delete_object'),
        'optAnim' => [
            'none' => t('opt.anim_none'), 'fade-in' => t('opt.anim_fade_in'), 'fade-out' => t('opt.anim_fade_out'),
            'fade-up' => t('opt.anim_fade_up'), 'fade-down' => t('opt.anim_fade_down'),
            'fade-left' => t('opt.anim_fade_left'), 'fade-right' => t('opt.anim_fade_right'),
            'grow' => t('opt.anim_grow'), 'shrink' => t('opt.anim_shrink'), 'strike' => t('opt.anim_strike'),
        ],
        'optTransition' => [
            'none' => t('bg.transition_none'),
            'fade' => t('bg.transition_fade'),
            'slide' => t('bg.transition_slide'),
            'convex' => t('bg.transition_convex'),
            'concave' => t('bg.transition_concave'),
            'zoom' => t('bg.transition_zoom'),
        ],
        'optPlay' => ['manual' => t('opt.play_manual'), 'click' => t('opt.play_click'), 'timed' => t('opt.play_timed')],
        'optArrow' => [
            'right' => t('opt.arrow_right'), 'left' => t('opt.arrow_left'), 'up' => t('opt.arrow_up'), 'down' => t('opt.arrow_down'),
            'double-h' => t('opt.arrow_double_h'), 'double-v' => t('opt.arrow_double_v'),
        ],
        'optBracket' => [
            'square-left' => t('opt.bracket_square_left'), 'square-right' => t('opt.bracket_square_right'),
            'round-left' => t('opt.bracket_round_left'), 'round-right' => t('opt.bracket_round_right'),
            'curly-left' => t('opt.bracket_curly_left'), 'curly-right' => t('opt.bracket_curly_right'),
        ],
        'optBubble' => [
            'rect-left' => t('opt.bubble_rect_left'), 'rect-right' => t('opt.bubble_rect_right'),
            'oval' => t('opt.bubble_oval'), 'cloud' => t('opt.bubble_cloud'),
        ],
        'optSec' => [0 => t('opt.duration_default'), 500 => t('opt.sec_0_5'), 1000 => t('opt.sec_1'), 2000 => t('opt.sec_2'), 3000 => t('opt.sec_3'), 5000 => t('opt.sec_5')],
        'optAutostartOff' => t('opt.autostart_off'),
        'shapeTriangle' => t('shape.triangle'),
        'shapeStar' => t('shape.star'),
        'shapeArrow' => t('shape.arrow'),
        'shapeBracket' => t('shape.bracket'),
        'shapeSpeechBubble' => t('shape.speech_bubble'),
        'shapeLine' => t('shape.line'),
        'newSlide' => t('editor.new_slide'),
        'duplicateSlide' => t('editor.duplicate_slide'),
        'importSlideToSet' => t('editor.import_slide_to_set'),
        'importSlideToSetPrompt' => t('editor.import_slide_to_set_prompt'),
        'importSlideToSetDone' => t('editor.import_slide_to_set_done'),
        'deleteSlide' => t('editor.delete_slide'),
        'deleteSlidesConfirm' => t('editor.delete_slides_confirm'),
        'slideLabel' => t('editor.slide_label'),
        'reorderSlide' => t('editor.reorder_slide'),
        'filmstripLabelPlaceholder' => t('editor.filmstrip_label_placeholder'),
        'keytipsSide' => t('editor.keytips_side'),
        'keytipsFilmstrip' => t('editor.keytips_filmstrip'),
        'unnamedSlide' => t('editor.unnamed_slide'),
        'togglePresentDisabled' => t('editor.toggle_present_disabled'),
        'slidePresentEnabled' => t('editor.slide_present_enabled'),
        'slidePresentDisabled' => t('editor.slide_present_disabled'),
        'slideGridTitle' => t('editor.slide_grid_title'),
        'slideGridOpen' => t('editor.slide_grid_open'),
        'slideGridSelected' => t('editor.slide_grid_selected'),
        'clipEmpty' => t('clip.empty'),
        'clipCopied' => t('clip.copied'),
        'clipCut' => t('clip.cut'),
        'clipPasted' => t('clip.pasted'),
        'insertPresTitle' => t('insertpres.title'),
        'insertPresBusy' => t('insertpres.busy'),
        'insertPresDone' => t('insertpres.done'),
        'clipSelectNone' => t('clip.select_none'),
        'clipRemove' => t('clip.remove'),
        'clipFrom' => t('clip.from'),
        'findNoMatches' => t('find.no_matches'),
        'findMatches' => t('find.matches'),
        'findHits' => t('find.hits'),
        'findReplaced' => t('find.replaced'),
        'findConfirmReplace' => t('find.confirm_replace'),
        'findGoto' => t('find.goto'),
        'notesOutlineDone' => t('notes.outline_done'),
        'slideGridSelectAll' => t('editor.slide_grid_select_all'),
        'slideGridSelectNone' => t('editor.slide_grid_select_none'),
        'slideGridThumbSize' => t('editor.slide_grid_thumb_size'),
        'applyTransitionSelected' => t('editor.apply_transition_selected'),
        'applyTransitionAll' => t('bg.apply_transition_all'),
        'transitionTitle' => t('bg.transition_title'),
        'autoAdvanceLabel' => t('bg.autoadvance_label'),
        'bgImage' => t('bg.image'),
        'bgVideo' => t('bg.video'),
        'bgRemove' => t('bg.remove'),
        'bgColor' => t('bg.color'),
        'bgGradient' => t('bg.gradient'),
        'bgNonePreview' => t('bg.none_preview'),
        'slideBgPreview' => t('ribbon.slide_bg_preview'),
        'slideMediaChange' => t('ribbon.slide_media_change'),
        'slideMediaHint' => t('ribbon.slide_media_hint'),
        'slideMediaExisting' => t('ribbon.slide_media_existing'),
        'slideMediaExistingEmpty' => t('ribbon.slide_media_existing_empty'),
        'notesTitle' => t('present.notes'),
    ],
    'presentConfig' => [
        'enabled' => !$isTemplateMode && $canEdit,
        'isOwner' => $perm === 'owner',
        'i18n' => [
            'copied' => t('present.copied'),
            'copyLink' => t('present.copy_link'),
            'screenPrimary' => t('present.screen_primary'),
            'screenSecondary' => t('present.screen_secondary'),
            'screenN' => t('present.screen_n'),
            'screenSingle' => t('present.screen_single'),
            'screenMultiHint' => t('present.screen_multi_hint'),
            'localStart' => t('present.local_start'),
            'localReopen' => t('present.local_reopen'),
        ],
    ],
    'spellcheck' => [
        'enabled' => $canEdit && Config::languageToolEnabled(),
        'browserEnabled' => Auth::spellcheckBrowserEnabled($me),
        'beforePresent' => Auth::spellcheckBeforePresent($me),
        'lang' => Auth::spellcheckLanguage($me),
        'htmlLang' => Auth::spellcheckLanguage($me),
        'i18n' => [
            'title' => t('spell.title'),
            'run' => t('spell.run'),
            'checking' => t('spell.checking'),
            'noIssues' => t('spell.no_issues'),
            'noIssuesShort' => t('spell.no_issues_short'),
            'issueCount' => t('spell.issue_count'),
            'kindTitle' => t('spell.kind_title'),
            'kindNotes' => t('spell.kind_notes'),
            'kindObject' => t('spell.kind_object'),
            'suggestion' => t('spell.suggestion'),
            'apply' => t('spell.apply'),
            'goto' => t('spell.goto'),
            'ignore' => t('spell.ignore'),
            'errorGeneric' => t('spell.error_generic'),
            'beforePresentHint' => t('spell.before_present_hint'),
            'proceedPresent' => t('spell.proceed_present'),
        ],
    ],
    'mediathek' => [
        'enabled' => $canEdit,
        'i18n' => [
            'title' => t('mediathek.title'),
            'choose' => t('mediathek.choose'),
            'actionInsert' => t('mediathek.action_insert'),
            'actionBackground' => t('mediathek.action_background'),
            'importing' => t('mediathek.importing'),
            'error' => t('mediathek.error'),
            /* 4.19.0: «Ähnliche suchen …» */
            'similar' => t('mediathek.similar'),
            'actionReplace' => t('mediathek.action_replace'),
            'similarTitle' => t('mediathek.similar_title'),
            'similarLoading' => t('mediathek.similar_loading'),
            'similarFailed' => t('mediathek.similar_failed'),
        ],
    ],
    'mediaLibrary' => [
        'i18n' => [
            'subInsert' => t('media_lib.sub_insert'),
            'subOverview' => t('media_lib.sub_overview'),
            'title' => t('media_lib.title'),
            'empty' => t('media_lib.empty'),
            'loading' => t('media_lib.loading'),
            'refresh' => t('media_lib.refresh'),
            'insertFromFiles' => t('media_lib.insert_ff'),
            'usedOn' => t('media_lib.used_on'),
            'unused' => t('media_lib.unused'),
            'delete' => t('media_lib.delete'),
            'deleteConfirm' => t('media_lib.delete_confirm'),
            'slideN' => t('media_lib.slide_n'),
            'kindImage' => t('media_lib.kind_image'),
            'kindVideo' => t('media_lib.kind_video'),
            'kindAudio' => t('media_lib.kind_audio'),
            'errorGeneric' => t('media_lib.error_generic'),
            'insertHint' => t('media_lib.insert_hint'),
            'inserted' => t('media_lib.inserted'),
            'useBackground' => t('media_lib.use_background'),
            'backgroundSet' => t('media_lib.background_set'),
            'cleanup' => t('media_lib.cleanup'),
            'cleanupConfirm' => t('media_lib.cleanup_confirm'),
            'cleanupDone' => t('media_lib.cleanup_done'),
            'cleanupNone' => t('media_lib.cleanup_none'),
            'shrinkRunning' => t('media_lib.shrink_running'),
            'shrinkDone' => t('media_lib.shrink_done'),
            'shrinkNone' => t('media_lib.shrink_none'),
            'shrinkSkipped' => t('media_lib.shrink_skipped'),
            'paketSize' => t('media_lib.paket_size'),
            'videoOriginal' => t('media_lib.video_original'),
            'videoGross' => t('media_lib.video_gross'),
        ],
    ],
    /* 4.4.0: Bild der Präsentation in die Medienverwaltung (MediaForge) speichern, api.php mf_ziele/mf_ablegen. */
    'mfSave' => [
        'enabled' => $canEdit,
        'i18n' => [
            'button' => t('mf_save.button'),
            'already' => t('mf_save.already'),
            'title' => t('mf_save.title'),
            'collection' => t('mf_save.collection'),
            'name' => t('mf_save.name'),
            'save' => t('mf_save.save'),
            'cancel' => t('mf_save.cancel'),
            'loading' => t('mf_save.loading'),
            'saving' => t('mf_save.saving'),
            'done' => t('mf_save.done'),
            'noTargets' => t('mf_save.no_targets'),
            'nameEmpty' => t('mf_save.name_empty'),
        ],
    ],
    'ribbon' => $canEdit ? [
        'layout' => RibbonLayout::layoutForClient($ribbonUserLayout, $ribbonContext),
        'defaultLayout' => RibbonLayout::defaultForClient($ribbonContext),
        'catalog' => RibbonLayout::catalogForClient($ribbonContext),
        'commands' => RibbonLayout::commandDefsForClient($ribbonContext),
        'apiUrl' => 'ribbon.php',
        'meta' => [
            'urls' => [
                'present' => 'present.php?id=' . urlencode($id) . '&slide=0',
                'preview' => 'preview.php?id=' . urlencode($id) . '&slide=0',
                'export' => 'export.php?id=' . urlencode($id),
            ],
            'masterSlideNav' => $showMasterSlideNav ? [
                'active' => $masterSlideNavActive,
                'setId' => $masterSlideSetId,
                'presentationId' => $masterSlideNavActive ? $masterSlideReturnId : $id,
                'returnId' => $masterSlideReturnId,
                'returnSlide' => $masterSlideReturnSlide,
                'title' => t($masterSlideNavActive ? 'editor.master_slide_back' : 'editor.master_slide_open'),
            ] : null,
            'masterSlideEditing' => $masterSlideNavActive,
            'masterSlideCommandsDisabled' => t('editor.master_slide_commands_disabled'),
            'displayOptions' => [
                'show_progress' => ($meta['show_progress'] ?? true) ? true : false,
                'show_controls' => ($meta['show_controls'] ?? true) ? true : false,
            ],
            'displayProgressTitle' => t('present.progress_bar'),
            'displayControlsTitle' => t('present.controls_toggle'),
        ],
        'i18n' => [
            'title' => t('ribbon.customize_title'),
            'search' => t('ribbon.customize_search'),
            'categoryAll' => t('ribbon.customize_category_all'),
            'tabAdd' => t('ribbon.customize_tab_add'),
            'tabRename' => t('ribbon.customize_tab_rename'),
            'tabDelete' => t('ribbon.customize_tab_delete'),
            'tabNamePrompt' => t('ribbon.customize_tab_name'),
            'groupAdd' => t('ribbon.customize_group_add'),
            'groupRename' => t('ribbon.customize_group_rename'),
            'groupDelete' => t('ribbon.customize_group_delete'),
            'groupNamePrompt' => t('ribbon.customize_group_name'),
            'newTab' => t('ribbon.customize_new_tab'),
            'newGroup' => t('ribbon.customize_new_group'),
            'reset' => t('ribbon.customize_reset'),
            'resetConfirm' => t('ribbon.customize_reset_confirm'),
            'save' => t('ribbon.customize_save'),
            'cancel' => t('common.cancel'),
            'remove' => t('ribbon.customize_remove'),
            'livePreviewHint' => t('ribbon.customize_live_preview'),
            'emptyLayout' => t('ribbon.customize_empty_layout'),
            'toggleTab' => t('ribbon.customize_toggle_tab'),
            'toggleGroup' => t('ribbon.customize_toggle_group'),
            'appearanceIconSize' => t('ribbon.appearance_icon_size'),
            'appearanceIconSmall' => t('ribbon.appearance_icon_small'),
            'appearanceIconMedium' => t('ribbon.appearance_icon_medium'),
            'appearanceIconLarge' => t('ribbon.appearance_icon_large'),
            'appearanceLabelsShow' => t('ribbon.appearance_labels_show'),
            'appearanceLabelsHide' => t('ribbon.appearance_labels_hide'),
            'appearanceGroupRows' => t('ribbon.appearance_group_rows'),
            'appearanceGroupRows1' => t('ribbon.appearance_group_rows_1'),
            'appearanceGroupRows2' => t('ribbon.appearance_group_rows_2'),
            'separatorAdd' => t('ribbon.customize_separator_add'),
            'rowSeparatorAdd' => t('ribbon.customize_row_separator_add'),
            'itemTileSmall' => t('ribbon.item_tile_small'),
            'itemTileLarge' => t('ribbon.item_tile_large'),
            'itemTileLargeNeedsRows' => t('ribbon.item_tile_large_needs_rows'),
            'itemTileSep1' => t('ribbon.item_tile_sep_1'),
            'itemTileSep2' => t('ribbon.item_tile_sep_2'),
            'itemTileTransition1' => t('ribbon.item_tile_transition_1'),
            'itemTileTransition2' => t('ribbon.item_tile_transition_2'),
            'itemTileTransition2NeedsRows' => t('ribbon.item_tile_transition_2_needs_rows'),
            'itemLabelShow' => t('ribbon.item_label_show'),
            'itemLabelHide' => t('ribbon.item_label_hide'),
            'errorSave' => t('ribbon.error_save'),
            'errorReset' => t('ribbon.error_reset'),
            'categories' => [
                'start' => t('ribbon.tab_start'),
                'insert' => t('ribbon.tab_insert'),
                'design' => t('ribbon.tab_design'),
                'present' => t('ribbon.tab_present'),
                'view' => t('ribbon.tab_view'),
            ],
        ],
    ] : null,
];

$editorSlidesData = Presentation::getSlides($id);
$editorCurrentSlide = $editorSlidesData['slides'][0] ?? null;

if ($isLayoutSetMode && $editorCurrentSlide) {
    $headerPresentationTitle = $meta['title'] . ' - ' . LayoutSet::slideLabel($editorCurrentSlide);
    $headerPresentationContext = null;
} else {
    $headerPresentationTitle = $meta['title'];
    $headerPresentationContext = 'edit';
}
$pageTitle = 'Editor · ' . $headerPresentationTitle;
$hideTopbar = true;
require __DIR__ . '/includes/header.php';
echo sf_app_ort_extra((string)$id);
?>
<div class="editor-topbar editor-topbar-slim">
  <div class="editor-topbar-left">
    <a href="<?= $isTemplateMode ? 'templates.php?tab=slides' : 'index.php' ?>" class="back-link">&larr; <?= $isTemplateMode ? h(t('nav.templates')) : h(t('editor.dashboard')) ?></a>
    <span class="topbar-context editor-topbar-context">
      <span class="topbar-context-sep" aria-hidden="true">|</span>
      <?php if (!empty($headerPresentationContext)): ?><span class="topbar-context-label"><?= h(t('header.context_edit')) ?></span><?php endif; ?>
      <span class="topbar-context-title" title="<?= h($headerPresentationTitle) ?>"><?= h($headerPresentationTitle) ?></span>
    </span>
  </div>
  <div class="editor-topbar-right">
    <?php if ($isTemplateMode): ?>
      <span class="perm-tag edit"><?= h(t('editor.template_badge')) ?></span>
      <span class="perm-tag <?= !empty($meta['template_shared']) ? 'edit' : 'view' ?>"><?= !empty($meta['template_shared']) ? 'Freigegeben' : 'Privat' ?></span>
    <?php else: ?>
      <span class="perm-tag <?= $perm === 'view' ? 'view' : 'edit' ?>"><?= $perm === 'owner' ? 'Eigentümer' : ($perm === 'edit' ? 'Bearbeiten' : 'Ansehen') ?></span>
    <?php endif; ?>
    <span id="saveStatus" class="save-status"><?= h(t('editor.saved')) ?></span>
  </div>
</div>
<?php if ($canEdit): ?>
<?php require __DIR__ . '/includes/editor_ribbon.php'; ?>
<?php endif; ?>

<?php if (!$canEdit): ?>
<div class="alert alert-success" style="margin:12px 24px;"><?= t('editor.view_only_notice') ?></div>
<?php endif; ?>

<?php if (!empty($_SESSION['import_warnings'])): ?>
<div class="alert alert-error" style="margin:12px 24px;">
  <strong><?= h(t('import.warnings_heading')) ?></strong>
  <ul style="margin:8px 0 0; padding-left:20px;">
    <?php foreach ($_SESSION['import_warnings'] as $w): ?>
      <li><?= h($w) ?></li>
    <?php endforeach; ?>
  </ul>
</div>
<?php unset($_SESSION['import_warnings']); ?>
<?php endif; ?>

<?php if (!$canEdit): ?>
<?php
$viewSlidesData = Presentation::getSlides($id);
$viewSlides = $viewSlidesData['slides'] ?? [];
$viewSwatches = array_map(function ($s) {
    $bg = $s['background'] ?? null;
    if (!$bg) return '#222';
    if (($bg['type'] ?? '') === 'color' || ($bg['type'] ?? '') === 'gradient') return $bg['value'] ?? '#222';
    return '#222';
}, $viewSlides);
$viewNotesHtml = array_map(fn($s) => Markdown::render($s['notes'] ?? ''), $viewSlides);
?>
<div class="view-only-layout">
  <div class="view-only-tabs" id="viewOnlyTabs">
    <?php foreach ($viewSlides as $i => $s): ?>
      <button type="button" class="view-only-tab<?= $i === 0 ? ' active' : '' ?>" data-view-index="<?= $i ?>" style="--dot-color: <?= h($viewSwatches[$i]) ?>;"><?= $i + 1 ?></button>
    <?php endforeach; ?>
  </div>
  <div class="view-only-main">
    <div class="view-only-slide-wrap">
      <div class="view-only-slide-frame" id="viewOnlySlideFrame">
        <div class="view-only-slide-scale" id="viewOnlySlideScale" style="width:<?= (int)$meta['width'] ?>px; height:<?= (int)$meta['height'] ?>px;">
          <?php foreach ($viewSlides as $i => $s): ?>
            <div class="view-only-slide" data-view-index="<?= $i ?>" <?= $i === 0 ? '' : 'style="display:none;"' ?>>
              <?= SlideRenderer::renderSlideThumbnailHtml($s, null) ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <aside class="view-only-notes">
      <div class="notes-panel-header"><span><?= h(t('notes.title')) ?></span></div>
      <?php foreach ($viewNotesHtml as $i => $nh): ?>
        <div class="view-only-notes-content" data-view-index="<?= $i ?>" <?= $i === 0 ? '' : 'style="display:none;"' ?>>
          <?= $nh !== '' ? $nh : '<span class="present-notes-empty">' . h(t('present.notes_empty')) . '</span>' ?>
        </div>
      <?php endforeach; ?>
    </aside>
  </div>
</div>
<script>
(function () {
  const W = <?= (int)$meta['width'] ?>, H = <?= (int)$meta['height'] ?>;
  const scaleEl = document.getElementById('viewOnlySlideScale');
  const frameEl = document.getElementById('viewOnlySlideFrame');
  const wrap = frameEl.parentElement;
  function applyScale() {
    const availW = wrap.clientWidth - 32;
    const availH = wrap.clientHeight - 32;
    const s = Math.min(availW / W, availH / H, 1);
    scaleEl.style.transform = 'scale(' + s + ')';
    frameEl.style.width = Math.round(W * s) + 'px';
    frameEl.style.height = Math.round(H * s) + 'px';
  }
  applyScale();
  window.addEventListener('resize', applyScale);
  document.querySelectorAll('.view-only-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const idx = btn.dataset.viewIndex;
      document.querySelectorAll('.view-only-tab').forEach(function (b) { b.classList.toggle('active', b === btn); });
      document.querySelectorAll('.view-only-slide').forEach(function (el) { el.style.display = el.dataset.viewIndex === idx ? '' : 'none'; });
      document.querySelectorAll('.view-only-notes-content').forEach(function (el) { el.style.display = el.dataset.viewIndex === idx ? '' : 'none'; });
    });
  });
})();
</script>
<?php else: ?>

<?php
/* Gemerkte Spaltenbreiten (HubSplit) schon im ersten Bild setzen, damit nichts springt; Werte sind in Auth::normalizeSplits auf ganze Pixel begrenzt. */
$sfSplits = Auth::getEditorUi($me)['splits'] ?? [];
$sfSplitStyle = '';
if (!empty($sfSplits['sf_editor_filmstrip'])) { $sfSplitStyle .= '--editor-filmstrip-width:' . (int)$sfSplits['sf_editor_filmstrip'] . 'px;'; }
if (!empty($sfSplits['sf_editor_props'])) { $sfSplitStyle .= '--editor-props-width:' . (int)$sfSplits['sf_editor_props'] . 'px;'; }
/* 3.9.4: eingeklappte Seitenleisten (HubSplit-Griff, Urs 27.11. «wie im PD») ebenfalls schon im ersten Bild. */
$sfCollapsed = Auth::getEditorUi($me)['collapsed'] ?? [];
$sfHasFilmstrip = !$isTemplateMode || $isLayoutSetMode;
$sfLayoutClass = ($sfHasFilmstrip ? '' : ' editor-layout-no-filmstrip')
    . (($sfHasFilmstrip && !empty($sfCollapsed['sf_editor_filmstrip'])) ? ' is-side-off' : '')
    . (!empty($sfCollapsed['sf_editor_props']) ? ' is-detail-off' : '');
$sfGripSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M15.4 7.4 14 6l-6 6 6 6 1.4-1.4-4.6-4.6z"/></svg>';
?>
<div class="editor-layout<?= $sfLayoutClass ?>"<?= $sfSplitStyle !== '' ? ' style="' . h($sfSplitStyle) . '"' : '' ?>>
  <?php /* Griffe zum Ein-/Ausklappen wie PD-Personenansicht (Hub .hub-split__grip, HubSplit); bleiben verborgen, bis HubSplit sie bindet. */ ?>
  <?php if ($sfHasFilmstrip): ?>
  <button type="button" class="hub-split__grip hub-split__grip--side" data-hub-split-toggle="side" aria-controls="sfFilmstripPanel" aria-expanded="<?= !empty($sfCollapsed['sf_editor_filmstrip']) ? 'false' : 'true' ?>" data-label-hide="<?= h(t('editor.filmstrip_hide')) ?>" data-label-show="<?= h(t('editor.filmstrip_show')) ?>" aria-label="<?= h(t('editor.filmstrip_hide')) ?>" title="<?= h(t('editor.filmstrip_hide')) ?>" hidden><?= $sfGripSvg ?></button>
  <?php endif; ?>
  <button type="button" class="hub-split__grip hub-split__grip--detail" data-hub-split-toggle="detail" aria-controls="editorRightSidebar" aria-expanded="<?= !empty($sfCollapsed['sf_editor_props']) ? 'false' : 'true' ?>" data-label-hide="<?= h(t('editor.props_hide')) ?>" data-label-show="<?= h(t('editor.props_show')) ?>" aria-label="<?= h(t('editor.props_hide')) ?>" title="<?= h(t('editor.props_hide')) ?>" hidden><?= $sfGripSvg ?></button>
  <?php if ($sfHasFilmstrip): ?>
  <aside class="options-panel options-panel-filmstrip" id="sfFilmstripPanel">
    <div class="editor-slides-toolbar">
      <?php if ($canEdit): ?>
        <button type="button" class="tool-btn-block" id="addSlideBtn">+ <?= h(t('editor.new_slide')) ?></button>
      <?php endif; ?>
    </div>
    <div id="slideFilmstrip" class="editor-slide-filmstrip"></div>
    <?php /* Trenner wie Hub-Vorlage Lab › Layout (.hub-split__resize, HubSplit): ziehen oder Pfeiltasten, Breite je Person in editor_ui.splits */ ?>
    <div class="hub-split__resize hub-split__resize--end" data-hub-split-resize="side" role="separator" aria-orientation="vertical" aria-label="<?= h(t('editor.resize_filmstrip')) ?>" title="<?= h(t('editor.resize_filmstrip')) ?>" tabindex="0"></div>
  </aside>
  <?php endif; ?>

  <main class="canvas-area" id="canvasArea">
    <div class="canvas-slide-view" id="canvasSlideView">
    <div class="canvas-scroll">
      <div id="stageWrap" class="stage-wrap">
        <div id="stageBgLayer" class="stage-bg-layer"></div>
        <div id="stageContainer"></div>
      </div>
    </div>
    <?php if (!$canEdit): ?>
    <div class="zoom-bar">
      <button type="button" class="zoom-btn" id="zoomOutBtn" title="<?= h(t('zoom.out')) ?>">&minus;</button>
      <span id="zoomLabel">100%</span>
      <button type="button" class="zoom-btn" id="zoomInBtn" title="<?= h(t('zoom.in')) ?>">+</button>
      <span class="zoom-sep"></span>
      <button type="button" class="zoom-btn zoom-btn-text" id="zoomFitBtn" title="<?= h(t('zoom.fit')) ?>"><?= h(t('zoom.fit')) ?></button>
    </div>
    <?php endif; ?>
    <?php if ($canEdit): ?>
    <?php $sfNotesOff = !empty($sfCollapsed['sf_editor_notes']); ?>
    <div class="notes-panel-editor<?= $sfNotesOff ? ' is-notes-off' : '' ?>" id="notesPanel">
      <div class="notes-resize-handle" id="notesResizeHandle" role="separator" aria-orientation="horizontal" aria-label="<?= h(t('notes.resize_hint')) ?>" title="<?= h(t('notes.resize_hint')) ?>" tabindex="0"></div>
      <div class="notes-panel-header">
        <?php /* Notizen ein-/ausklappen wie die Seitenspalten (3.12.19, Urs 27.11.); eingeklappt bleibt die Leiste mit Abspielen unten. */ ?>
        <span class="notes-panel-title"><button type="button" class="hub-icon-btn notes-toggle" id="notesToggleBtn" aria-controls="slideNotesInput" aria-expanded="<?= $sfNotesOff ? 'false' : 'true' ?>" data-label-hide="<?= h(t('notes.hide')) ?>" data-label-show="<?= h(t('notes.show')) ?>" aria-label="<?= h(t($sfNotesOff ? 'notes.show' : 'notes.hide')) ?>" title="<?= h(t($sfNotesOff ? 'notes.show' : 'notes.hide')) ?>"><?= $sfGripSvg ?></button><?= h(t('notes.title')) ?></span>
        <?php /* Abspielen mittig in der Notizen-Leiste (3.12.18, Urs 27.11.: «Das Abspielen stört mich … in dieser Leiste, zentriert»). */ ?>
        <button type="button" class="hub-btn hub-btn--sm sf-stage-play" id="stagePlayBtn" title="<?= h(t('props.anim_play_hint')) ?>"><span aria-hidden="true">▶</span> <?= h(t('props.anim_play')) ?></button>
        <span><?= t('notes.hint') ?></span>
      </div>
      <?php /* Notizen formatiert bearbeiten (3.12.41): Feld zeigt formatiert, gespeichert wird die Auszeichnung (SfMarkup).
               Formatiert wird seit 3.12.49 über das Menüband «Start» › Zeichen/Schriftfarbe (Urs 27.11.: Leiste «etwas zu klotzig»). */ ?>
      <div id="slideNotesInput" class="notes-rich-input is-empty" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?= h(t('notes.title')) ?>" data-placeholder="<?= h(t('notes.placeholder')) ?>"></div>
    </div>
    <?php endif; ?>
    </div>
    <?php if ($canEdit && (!$isTemplateMode || $isLayoutSetMode)): ?>
    <div class="canvas-grid-view" id="canvasGridView" hidden>
      <div class="editor-slide-grid-panel" id="slideGridPanel">
        <div class="editor-slide-grid-toolbar">
          <div class="editor-slide-grid-toolbar-row">
            <span class="editor-slide-grid-selection" id="slideGridSelectionInfo"></span>
            <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideGridSelectAllBtn"><?= h(t('editor.slide_grid_select_all')) ?></button>
            <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideGridSelectNoneBtn"><?= h(t('editor.slide_grid_select_none')) ?></button>
            <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideGridGruppeBtn" hidden title="<?= h(t('sg.grid_gruppe_title')) ?>"><?= h(t('sg.grid_gruppe')) ?></button>
            <select class="hub-btn hub-btn--ghost hub-btn--sm sf-grid-gruppe-sel" id="slideGridGruppeSel" hidden aria-label="<?= h(t('sg.grid_zu_gruppe')) ?>"></select>
            <span class="editor-slide-grid-toolbar-hint"><?= h(t('editor.slide_grid_ribbon_hint')) ?></span>
          </div>
        </div>
        <div class="editor-slide-grid-scroll">
          <div class="editor-slide-grid" id="slideGrid"></div>
        </div>
        <div class="editor-grid-statusbar" id="slideGridStatusBar">
          <label class="editor-grid-statusbar-label" for="gridThumbSizeSlider"><?= h(t('editor.slide_grid_thumb_size')) ?></label>
          <input type="range" data-hub-range data-hub-range-unit="px" id="gridThumbSizeSlider" class="editor-grid-thumb-slider" min="100" max="360" step="4" value="<?= (int)Auth::editorGridThumbMin($me) ?>">
        </div>
      </div>
    </div>
    <?php endif; ?>
  </main>

  <?php if ($canEdit): ?>
  <?php
  $sideTabIcon = static function (string $name): string {
      $icons = [
          'templates' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="14" rx="1.5"/><path d="M3 9h18"/><path d="M8 4v14"/></svg>',
          'format' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20h6"/><path d="M7 20V6.5"/><path d="M4 6.5h6"/><path d="M14 20l3.5-14h1L22 20"/><path d="M15.2 15h5.1"/></svg>',
          'position' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18"/><path d="M3 12h18"/><path d="M12 3l3 3M12 3L9 6"/><path d="M12 21l3-3M12 21l-3-3"/><path d="M3 12l3-3M3 12l3 3"/><path d="M21 12l-3-3M21 12l-3 3"/></svg>',
          'effects' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3z"/><path d="M18.5 15.5l.9 2.6 2.6.9-2.6.9-.9 2.6-.9-2.6-2.6-.9 2.6-.9.9-2.6z"/></svg>',
          'spell' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19V6.5A1.5 1.5 0 0 1 5.5 5H14"/><path d="M8 19h12.5A1.5 1.5 0 0 0 22 17.5V9"/><path d="M8 9h7"/><path d="M8 13h5"/><path d="M15 17l2 2 4-5"/></svg>',
          'timeline' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h16"/><path d="M17 9l3 3-3 3"/><circle cx="7" cy="12" r="1.6"/><circle cx="13" cy="12" r="1.6"/><path d="M7 10V5"/><path d="M13 14v5"/></svg>',
          'media' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="12" r="2.2"/><path d="M13 15l2.2-2.5a1 1 0 0 1 1.5 0L21 17"/></svg>',
      ];
      return $icons[$name] ?? '';
  };
  ?>
  <div class="editor-right-sidebar" id="editorRightSidebar">
    <div class="hub-split__resize hub-split__resize--start" data-hub-split-resize="detail" role="separator" aria-orientation="vertical" aria-label="<?= h(t('editor.resize_props')) ?>" title="<?= h(t('editor.resize_props')) ?>" tabindex="0"></div>
    <aside class="props-panel-wrap props-sidebar-a props-sidebar-tabs" id="propsPanelWrap">
      <nav class="props-side-tabs" id="propsSideTabs" role="tablist" aria-label="<?= h(t('props.side_tabs')) ?>">
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabTemplates" data-side-tab="templates" aria-selected="true" aria-controls="propsSidePanelTemplates" title="<?= h(t('props.side_tab_templates')) ?>">
          <?= $sideTabIcon('templates') ?>
          <span class="sr-only"><?= h(t('props.side_tab_templates')) ?></span>
        </button>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabFormat" data-side-tab="format" aria-selected="false" aria-controls="propsSidePanelFormat" title="<?= h(t('props.side_tab_format')) ?>">
          <?= $sideTabIcon('format') ?>
          <span class="sr-only"><?= h(t('props.side_tab_format')) ?></span>
        </button>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabPosition" data-side-tab="position" aria-selected="false" aria-controls="propsSidePanelPosition" title="<?= h(t('props.side_tab_position')) ?>">
          <?= $sideTabIcon('position') ?>
          <span class="sr-only"><?= h(t('props.side_tab_position')) ?></span>
        </button>
        <?php /* Zeitstrahl (3.12.48): nur sichtbar, solange ein Zeitstrahl markiert ist (editor.js renderTimelinePanel). */ ?>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabTimeline" data-side-tab="timeline" aria-selected="false" aria-controls="propsSidePanelTimeline" title="<?= h(t('timeline.tab')) ?>" hidden>
          <?= $sideTabIcon('timeline') ?>
          <span class="sr-only"><?= h(t('timeline.tab')) ?></span>
        </button>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabEffects" data-side-tab="effects" aria-selected="false" aria-controls="propsSidePanelEffects" title="<?= h(t('props.side_tab_effects')) ?>">
          <?= $sideTabIcon('effects') ?>
          <span class="sr-only"><?= h(t('props.side_tab_effects')) ?></span>
        </button>
        <?php if (Config::languageToolEnabled()): ?>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabSpell" data-side-tab="spell" aria-selected="false" aria-controls="propsSidePanelSpell" title="<?= h(t('props.side_tab_spell')) ?>">
          <?= $sideTabIcon('spell') ?>
          <span class="sr-only"><?= h(t('props.side_tab_spell')) ?></span>
        </button>
        <?php endif; ?>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabMedia" data-side-tab="media" aria-selected="false" aria-controls="propsSidePanelMedia" title="<?= h(t('props.side_tab_media')) ?>">
          <?= $sideTabIcon('media') ?>
          <span class="sr-only"><?= h(t('props.side_tab_media')) ?></span>
        </button>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabClipboard" data-side-tab="clipboard" aria-selected="false" aria-controls="propsSidePanelClipboard" title="<?= h(t('clip.title')) ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5h6v2.5H9z" fill="currentColor" stroke="none"/><path d="M8.5 11.5h7M8.5 15h4.5"/></svg>
          <span class="sr-only"><?= h(t('clip.title')) ?></span>
        </button>
        <button type="button" class="props-side-tab" role="tab" id="propsSideTabSignforge" data-side-tab="signforge" aria-selected="false" aria-controls="propsSidePanelSignforge" title="<?= h(t('sg.title')) ?>" hidden>
          <?php /* 4.55.0: nur sichtbar, wenn SignForge im selben Hub antwortet (api signforge_info). */ ?>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/><path d="M8 10l2.5 2.5L16 7.5"/></svg>
          <span class="sr-only"><?= h(t('sg.title')) ?></span>
        </button>
        <button type="button" class="props-side-tab props-side-tab-customize" id="ribbonCustomizeBtn" title="<?= h(t('ribbon.customize_title')) ?>" aria-label="<?= h(t('ribbon.customize_short')) ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4.5h4.5M10.5 4.5h5"/><rect x="3" y="7" width="18" height="11.5" rx="1.5"/><rect x="5.5" y="9.5" width="3.8" height="6.5" rx="0.7"/><rect x="10.8" y="9.5" width="3.8" height="6.5" rx="0.7"/><path d="M15.4 18.2l5.5-5.5 2 2-5.5 5.5-2.55.55.55-2.55z" fill="currentColor" stroke="none"/></svg>
        </button>
      </nav>

      <div class="props-side-panels" id="propsSidePanels">
        <section class="props-side-panel is-active" id="propsSidePanelTemplates" data-side-panel="templates" role="tabpanel" aria-labelledby="propsSideTabTemplates">
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('props.side_tab_templates')) ?></h2>
          </header>
          <div class="props-side-panel-body">
            <div class="props-templates-section" id="propsTemplatesPanel"></div>
          </div>
        </section>

        <section class="props-side-panel" id="propsSidePanelFormat" data-side-panel="format" role="tabpanel" aria-labelledby="propsSideTabFormat" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('props.side_tab_format')) ?></h2>
          </header>
          <div class="props-pos-subtabs" id="propsFormatSubtabs" role="tablist" hidden>
            <?php /* 4.9.4 (Urs 29.11. «Das kannst du übrigens links darstellen»): Format links, dann Effekte, Vorlagen. */ ?>
            <button type="button" class="props-pos-subtab active" role="tab" data-format-subtab="format" aria-selected="true"><?= h(t('props.side_format_style')) ?></button>
            <button type="button" class="props-pos-subtab" role="tab" data-format-subtab="stil" aria-selected="false"><?= h(t('props.side_format_stil')) ?></button>
            <button type="button" class="props-pos-subtab" role="tab" data-format-subtab="templates" aria-selected="false"><?= h(t('props.side_format_templates')) ?></button>
          </div>
          <div class="props-side-panel-body" id="propsSelectionBody">
            <div class="props-format-subpanel" data-format-panel="stil" hidden>
              <div class="props-text-panel" id="propsTextStilPanel"></div>
            </div>
            <div class="props-format-subpanel" data-format-panel="templates" hidden>
              <div class="props-text-templates-panel" id="propsTextTemplatesPanel"></div>
            </div>
            <div class="props-format-subpanel is-active" data-format-panel="format">
              <div class="props-object-widgets" id="propsObjectWidgets">
                <?php require __DIR__ . '/includes/editor_ribbon_object.php'; ?>
              </div>
              <div class="props-object-panel" id="propsObjectPanel" hidden aria-hidden="true"></div>
            </div>
          </div>
          <footer class="props-side-panel-footer" id="propsFormatFooter">
            <div class="ribbon-group ribbon-props-section ribbon-group-object-delete" id="ribbonObjectDeleteGroup">
              <div class="ribbon-group-content ribbon-props-section-body">
                <button type="button" class="button button-danger button-sm hub-btn hub-btn--danger hub-btn--sm" id="deleteObjBtn" style="width:100%;" disabled><?= h(t('props.delete_object')) ?></button>
              </div>
            </div>
          </footer>
        </section>

        <section class="props-side-panel" id="propsSidePanelPosition" data-side-panel="position" role="tabpanel" aria-labelledby="propsSideTabPosition" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('props.side_tab_position')) ?></h2>
          </header>
          <div class="props-pos-subtabs" id="propsPosSubtabs" role="tablist">
            <button type="button" class="props-pos-subtab active" role="tab" data-pos-subtab="layout" aria-selected="true"><?= h(t('props.side_pos_layout')) ?></button>
            <button type="button" class="props-pos-subtab" role="tab" data-pos-subtab="layers" aria-selected="false"><?= h(t('props.side_pos_layers')) ?></button>
          </div>
          <div class="props-side-panel-body">
            <div class="props-pos-subpanel is-active" data-pos-panel="layout">
              <div class="props-position-panel" id="propsPositionPanel"></div>
            </div>
            <div class="props-pos-subpanel" data-pos-panel="layers" hidden>
              <div class="props-layers-section" id="propsLayersPanel"></div>
            </div>
          </div>
        </section>

        <section class="props-side-panel" id="propsSidePanelTimeline" data-side-panel="timeline" role="tabpanel" aria-labelledby="propsSideTabTimeline" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('timeline.tab')) ?></h2>
          </header>
          <div class="props-side-panel-body">
            <div class="props-timeline-panel" id="propsTimelinePanel"></div>
          </div>
        </section>

        <section class="props-side-panel" id="propsSidePanelEffects" data-side-panel="effects" role="tabpanel" aria-labelledby="propsSideTabEffects" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('props.side_tab_effects')) ?></h2>
          </header>
          <div class="props-side-panel-body">
            <div class="props-effects-panel" id="propsEffectsPanel">
              <div class="props-empty"><?= t('props.empty') ?></div>
            </div>
          </div>
        </section>

        <?php if (Config::languageToolEnabled()): ?>
        <section class="props-side-panel" id="propsSidePanelSpell" data-side-panel="spell" role="tabpanel" aria-labelledby="propsSideTabSpell" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('props.side_tab_spell')) ?></h2>
          </header>
          <div class="props-side-panel-body">
            <aside class="spell-panel spell-panel--embedded" id="spellPanel" aria-label="<?= h(t('spell.title')) ?>">
              <div class="spell-panel-toolbar">
                <button type="button" class="button button-sm hub-btn hub-btn--primary hub-btn--sm" id="spellRunBtn"><?= h(t('spell.run')) ?></button>
                <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="spellProceedBtn" hidden><?= h(t('spell.proceed_present')) ?></button>
                <span class="spell-status" id="spellStatus"></span>
              </div>
              <div class="spell-panel-body" id="spellResults"></div>
            </aside>
          </div>
        </section>
        <?php endif; ?>

        <section class="props-side-panel" id="propsSidePanelSignforge" data-side-panel="signforge" role="tabpanel" aria-labelledby="propsSideTabSignforge" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('sg.title')) ?></h2>
          </header>
          <div class="props-pos-subtabs" id="propsSgSubtabs" role="tablist" aria-label="<?= h(t('sg.title')) ?>">
            <button type="button" class="props-pos-subtab active" role="tab" data-sg-subtab="zeit" aria-selected="true"><?= h(t('sg.sub_zeit')) ?></button>
            <button type="button" class="props-pos-subtab" role="tab" data-sg-subtab="termine" aria-selected="false" tabindex="-1"><?= h(t('sg.sub_termine')) ?></button>
            <button type="button" class="props-pos-subtab" role="tab" data-sg-subtab="gruppen" aria-selected="false" tabindex="-1"><?= h(t('sg.sub_gruppen')) ?></button>
          </div>
          <div class="props-side-panel-body" id="propsSgBody"></div>
        </section>

        <section class="props-side-panel" id="propsSidePanelClipboard" data-side-panel="clipboard" role="tabpanel" aria-labelledby="propsSideTabClipboard" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('clip.title')) ?></h2>
          </header>
          <div class="props-side-panel-body">
            <p class="props-hint"><?= h(t('clip.hint')) ?></p>
            <div class="slide-clip-actions">
              <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideClipCopyBtn"><?= h(t('clip.copy')) ?></button>
              <button type="button" class="button button-sm hub-btn hub-btn--primary hub-btn--sm" id="slideClipPasteBtn"><?= h(t('clip.paste')) ?></button>
            </div>
            <div id="slideClipList" class="slide-clip-list"></div>
            <div class="slide-clip-actions">
              <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideClipClearBtn"><?= h(t('clip.clear')) ?></button>
            </div>
          </div>
        </section>

        <section class="props-side-panel" id="propsSidePanelMedia" data-side-panel="media" role="tabpanel" aria-labelledby="propsSideTabMedia" hidden>
          <header class="props-side-panel-head">
            <h2 class="props-side-panel-title"><?= h(t('props.side_tab_media')) ?></h2>
          </header>
          <div class="props-pos-subtabs" id="propsMediaSubtabs" role="tablist" aria-label="<?= h(t('props.side_tab_media')) ?>">
            <?php /* 4.9.3 (Urs 29.11.): Bild | Hintergrund | Übersicht; der Editor setzt den aktiven Unterreiter beim Öffnen. */ ?>
            <button type="button" class="props-pos-subtab" role="tab" id="mediaSubtabEdit" data-media-subtab="bild" aria-selected="false" aria-controls="propsMediaSubEdit" tabindex="-1"><?= h(t('media_edit.sub_bild')) ?></button>
            <button type="button" class="props-pos-subtab" role="tab" id="mediaSubtabBg" data-media-subtab="hintergrund" aria-selected="false" aria-controls="propsMediaSubBg" tabindex="-1"><?= h(t('media_edit.sub_bg')) ?></button>
            <button type="button" class="props-pos-subtab active" role="tab" id="mediaSubtabOverview" data-media-subtab="overview" aria-selected="true" aria-controls="propsMediaSubOverview"><?= h(t('media_lib.sub_overview')) ?></button>
          </div>
          <div class="props-side-panel-body">
            <div class="props-media-subpanel" id="propsMediaSubEdit" data-media-panel="bild" role="tabpanel" aria-labelledby="mediaSubtabEdit" hidden>
              <div class="props-media-edit" id="propsMediaEditPanel"></div>
            </div>
            <div class="props-media-subpanel" id="propsMediaSubBg" data-media-panel="hintergrund" role="tabpanel" aria-labelledby="mediaSubtabBg" hidden>
              <div class="props-media-edit" id="propsMediaBgPanel"></div>
            </div>
            <div class="props-media-subpanel is-active" id="propsMediaSubOverview" data-media-panel="overview" role="tabpanel" aria-labelledby="mediaSubtabOverview">
            <div class="props-media-section" id="propsMediaPanel">
              <div class="props-media-accordion open" id="propsMediaAccordion">
                <div class="props-media-body props-section-body">
                  <div class="media-library-header">
                    <div class="media-library-header-actions">
                      <button type="button" class="hub-btn hub-btn--sm" id="mediaLibraryRefresh"><?= h(t('media_lib.refresh')) ?></button>
                      <?php if ($canEdit): ?>
                      <button type="button" class="hub-btn hub-btn--sm" id="mediaLibraryInsertFf"><?= h(t('media_lib.insert_ff')) ?></button>
                      <button type="button" class="hub-btn hub-btn--sm" id="mediaLibraryCleanup" disabled><?= h(t('media_lib.cleanup')) ?></button>
                      <?php endif; ?>
                    </div>
                  </div>
                  <?php if ($canEdit): ?>
                  <p class="media-library-hint"><?= h(t('media_lib.insert_hint')) ?></p>
                  <?php endif; ?>
                  <div class="media-library-status" id="mediaLibraryStatus" role="status" aria-live="polite"></div>
                  <div class="media-library-list" id="mediaLibraryList"></div>
                </div>
              </div>
            </div>
            </div>
          </div>
        </section>
      </div>
    </aside>
  </div>
  <?php endif; ?>
</div>
<?php endif; // canEdit-Verzweigung Editor-Layout ?>

<?php if ($canEdit): ?>
<form method="post" id="metaSettingsForm" class="hidden-form" hidden aria-hidden="true">
  <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
  <input type="hidden" name="action" value="resize">
</form>

<div class="modal-backdrop" id="slideBgGradientModal" aria-hidden="true">
  <div class="modal modal-sm">
    <h2 class="sf-dialog-title modal-dialog-title"><?= h(t('bg.gradient')) ?></h2>
    <div class="modal-dialog-body">
    <div class="row">
      <div><label for="bgGradColor1"><?= h(t('bg.color1')) ?></label><input type="color" id="bgGradColor1" value="#3a6c8d" style="width:100%; height:36px;"></div>
      <div><label for="bgGradColor2"><?= h(t('bg.color2')) ?></label><input type="color" id="bgGradColor2" value="#87b42b" style="width:100%; height:36px;"></div>
    </div>
    <div style="margin-top:12px;">
      <label for="bgGradAngle" id="bgGradAngleLabel"><?= h(t('bg.angle')) ?> (90°)</label>
      <input type="range" id="bgGradAngle" min="0" max="360" value="90" style="width:100%;" data-hub-range data-hub-range-unit="°">
    </div>
    <div class="object-gradient-preview" id="slideBgGradientPreview" aria-hidden="true"></div>
    </div>
    <div class="present-config-panel-footer modal-actions">
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideBgGradientModalClose"><?= h(t('common.close')) ?></button>
      <button type="button" class="button button-sm hub-btn hub-btn--primary hub-btn--sm" id="slideBgGradientModalApply"><?= h(t('tpl.save')) ?></button>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="slideBgMediaModal" aria-hidden="true">
  <div class="modal modal-sm slide-bg-media-modal" role="dialog" aria-modal="true" aria-labelledby="slideBgMediaModalTitle">
    <h2 id="slideBgMediaModalTitle" class="sf-dialog-title modal-dialog-title"><?= h(t('bg.image')) ?></h2>
    <p class="sf-dialog-hint modal-dialog-hint slide-bg-media-modal-hint"><?= h(t('ribbon.slide_media_hint')) ?></p>
    <div class="modal-dialog-body">
    <div class="slide-bg-media-modal-preview" id="slideBgMediaModalPreview" hidden></div>
    <div class="slide-bg-media-modal-actions">
      <button type="button" class="button hub-btn hub-btn--primary" id="slideBgMediaModalBrowse"><?= h(t('ribbon.slide_pick_file')) ?></button>
      <?php if ($canEdit): ?>
      <button type="button" class="button button-ghost hub-btn hub-btn--ghost" id="slideBgMediaModalLibrary"><?= h(t('mediathek.open_from_bg')) ?></button>
      <?php endif; ?>
    </div>
    <div class="slide-bg-media-modal-existing" id="slideBgMediaModalExisting" hidden>
      <h3 class="slide-bg-media-modal-existing-title present-config-section-title" id="slideBgMediaModalExistingTitle"><?= h(t('ribbon.slide_media_existing')) ?></h3>
      <div class="slide-bg-media-modal-existing-grid" id="slideBgMediaModalExistingGrid" role="list"></div>
      <p class="slide-bg-media-modal-existing-empty" id="slideBgMediaModalExistingEmpty" hidden><?= h(t('ribbon.slide_media_existing_empty')) ?></p>
    </div>
    </div>
    <div class="present-config-panel-footer modal-actions">
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideBgMediaModalRemove"><?= h(t('bg.remove')) ?></button>
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="slideBgMediaModalClose"><?= h(t('common.close')) ?></button>
    </div>
  </div>
</div>


<?php if ($canEdit && !$isTemplateMode): ?>
<div class="modal-backdrop" id="exportModal" aria-hidden="true">
  <div class="modal export-modal" role="dialog" aria-modal="true" aria-labelledby="exportModalTitle">
    <div class="sf-dialog-header share-modal-header">
      <h2 id="exportModalTitle" class="sf-dialog-title"><?= h(t('editor.export')) ?></h2>
      <button type="button" class="sf-dialog-close" id="exportModalClose" aria-label="<?= h(t('common.close')) ?>">×</button>
    </div>
    <p class="sf-dialog-hint"><?= h(t('export.intro')) ?></p>
    <div class="share-modal-scroll">
      <div class="present-config-section">
        <div class="present-config-section-title"><?= h(t('export.single_file')) ?></div>
        <p class="props-video-note" style="margin:0 0 10px;"><?= t('export.single_file_desc') ?></p>
        <a class="button button-sm hub-btn hub-btn--primary hub-btn--sm" href="export.php?id=<?= urlencode($id) ?>&amp;format=html" data-export-download><?= h(t('export.download_html')) ?></a>
      </div>
      <div class="present-config-section">
        <div class="present-config-section-title"><?= h(t('export.zip_heading')) ?></div>
        <p class="props-video-note" style="margin:0 0 10px;"><?= t('export.zip_desc') ?></p>
        <a class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" href="export.php?id=<?= urlencode($id) ?>&amp;format=zip" data-export-download><?= h(t('export.download_zip')) ?></a>
      </div>
      <div class="present-config-section">
        <div class="alert alert-success" style="margin:0;"><?= t('export.reimport_hint') ?></div>
      </div>
      <div class="present-config-section">
        <div class="present-config-section-title"><?= h(t('export.pptx_heading')) ?></div>
        <p class="props-video-note" style="margin:0 0 10px;"><?= t('export.pptx_desc') ?></p>
        <a class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" href="export.php?id=<?= urlencode($id) ?>&amp;format=pptx" data-export-download><?= h(t('export.download_pptx')) ?></a>
      </div>
      <div class="present-config-section">
        <div class="present-config-section-title"><?= h(t('export.odp_heading')) ?></div>
        <p class="props-video-note" style="margin:0 0 10px;"><?= t('export.odp_desc') ?></p>
        <a class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" href="export.php?id=<?= urlencode($id) ?>&amp;format=odp" data-export-download><?= h(t('export.download_odp')) ?></a>
      </div>
      <div class="present-config-section">
        <div class="present-config-section-title"><?= h(t('export.pdf_heading')) ?></div>
        <p class="props-video-note" style="margin:0 0 10px;"><?= t('export.pdf_desc') ?></p>
        <a class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" href="pdf_export.php?id=<?= urlencode($id) ?>" target="_blank" rel="noopener noreferrer"><?= h(t('export.open_pdf_view')) ?></a>
      </div>
    </div>
    <div class="present-config-panel-footer modal-actions">
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="exportModalDone"><?= h(t('common.close')) ?></button>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="modal-backdrop" id="notesOutlineModal" aria-hidden="true">
  <div class="modal notes-outline-modal" role="dialog" aria-modal="true" aria-labelledby="notesOutlineTitle">
    <div class="sf-dialog-header">
      <h2 id="notesOutlineTitle" class="sf-dialog-title"><?= h(t('notes.outline_title')) ?></h2>
      <button type="button" class="sf-dialog-close" id="notesOutlineClose" aria-label="<?= h(t('common.close')) ?>">&times;</button>
    </div>
    <p class="sf-dialog-hint"><?= h(t('notes.outline_hint')) ?></p>
    <div class="notes-outline-choices">
      <button type="button" class="notes-outline-choice" data-outline-style="headings">
        <span class="notes-outline-choice-label"><?= h(t('import.hierarchy_style_headings')) ?></span>
        <span class="notes-outline-choice-demo"># Hauptpunkt 1<br>## Unterpunkt 7<br>### Unter Unterpunkt 2</span>
      </button>
      <button type="button" class="notes-outline-choice" data-outline-style="path">
        <span class="notes-outline-choice-label"><?= h(t('import.hierarchy_style_path')) ?></span>
        <span class="notes-outline-choice-demo"><strong>Hauptpunkt 1 &gt; Unterpunkt 7 &gt; Unter Unterpunkt 2</strong></span>
      </button>
    </div>
    <div class="notes-outline-status" id="notesOutlineStatus" role="status"></div>
    <div class="present-config-panel-footer modal-actions">
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="notesOutlineDone"><?= h(t('common.close')) ?></button>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="findReplaceModal" aria-hidden="true">
  <div class="modal find-replace-modal" role="dialog" aria-modal="true" aria-labelledby="findReplaceTitle">
    <div class="sf-dialog-header">
      <h2 id="findReplaceTitle" class="sf-dialog-title"><?= h(t('find.title')) ?></h2>
      <button type="button" class="sf-dialog-close" id="findReplaceClose" aria-label="<?= h(t('common.close')) ?>">×</button>
    </div>
    <p class="sf-dialog-hint"><?= h(t('find.hint')) ?></p>
    <div class="find-replace-fields">
      <label class="find-replace-field">
        <span><?= h(t('find.search')) ?></span>
        <input type="text" id="findSearchInput" class="input" autocomplete="off">
      </label>
      <label class="find-replace-field">
        <span><?= h(t('find.replace')) ?></span>
        <input type="text" id="findReplaceInput" class="input" autocomplete="off">
      </label>
      <label class="find-replace-check">
        <input type="checkbox" id="findCaseSensitive">
        <span><?= h(t('find.case_sensitive')) ?></span>
      </label>
      <label class="find-replace-check">
        <input type="checkbox" id="findIncludeNotes" checked>
        <span><?= h(t('find.include_notes')) ?></span>
      </label>
    </div>
    <div class="find-replace-status" id="findReplaceStatus" role="status"></div>
    <div class="find-replace-results" id="findReplaceResults"></div>
    <div class="present-config-panel-footer modal-actions">
      <button type="button" class="button button-sm hub-btn hub-btn--primary hub-btn--sm" id="findDoSearchBtn"><?= h(t('find.do_search')) ?></button>
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="findDoReplaceBtn"><?= h(t('find.do_replace')) ?></button>
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="findReplaceDone"><?= h(t('common.close')) ?></button>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="elementLinksModal">
  <div class="modal modal-element-config">
    <h2 class="sf-dialog-title modal-dialog-title"><?= h(t('elements.element_links_modal_title')) ?></h2>
    <p class="sf-dialog-hint modal-dialog-hint"><?= h(t('elements.element_links_modal_desc')) ?></p>
    <div id="elementLinksModalBody" class="element-links-modal-body modal-dialog-body"></div>
    <div class="present-config-panel-footer modal-actions">
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" id="elementLinksModalClose"><?= h(t('common.close')) ?></button>
      <button type="button" class="button button-sm hub-btn hub-btn--primary hub-btn--sm" id="elementLinksModalSave"><?= h(t('tpl.save')) ?></button>
    </div>
  </div>
</div>

<div class="modal-backdrop" id="templateModal">
  <div class="modal">
    <h2 class="sf-dialog-title modal-dialog-title"><?= h(t('editor.apply_template')) ?></h2>
    <p class="sf-dialog-hint modal-dialog-hint"><?= h(t('template_modal.hint')) ?></p>
    <div id="templateList" class="modal-dialog-body" style="max-height:340px; overflow-y:auto;"></div>
    <div class="present-config-panel-footer modal-actions">
      <button type="button" class="button button-ghost button-sm hub-btn hub-btn--ghost hub-btn--sm" onclick="document.getElementById('templateModal').classList.remove('open')"><?= h(t('common.close')) ?></button>
    </div>
  </div>
</div>


<script>
window.SF_BOOTSTRAP = <?= json_encode($bootstrap, JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="assets/js/present-config.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/spellcheck.js?v=<?= ASSET_VERSION ?>"></script>
<script src="https://cdn.jsdelivr.net/npm/konva@9/konva.min.js"></script>
<?php if ($canEdit): /* 4.2: Medien-Bibliothek (MediaForge) über den Hub-Baustein HubMedia; Stil in hub-kit.css */ ?>
<script src="<?= h(sf_hub_asset('js/hub-media.js')) ?>"></script>
<?php /* 4.13.0: Adressfelder richtigstellen (Hub-Standard «Adressfelder», Webseiten-Objekt p_wsUrl). */ ?>
<script src="<?= h(sf_hub_asset('js/hub-url.js')) ?>"></script>
<?php endif; ?>
<?php if ($canEdit): ?>
<script src="assets/js/modal-backdrop.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/ui-dialog.js?v=<?= ASSET_VERSION ?>"></script>
<?php /* Menüband = Hub-Bausteine (3.12.0): Kürzel, Anpassen, Raster/Reiter aus dem Hub; SlideForge liefert Inhalt und Ablage */ ?>
<script src="<?= h(sf_hub_asset('js/hub-shortcuts.js')) ?>"></script>
<script src="<?= h(sf_hub_asset('js/hub-ribbon-customize.js')) ?>"></script>
<script src="<?= h(sf_hub_asset('js/hub-number-step.js')) ?>"></script>
<script src="<?= h(sf_hub_asset('js/hub-date-picker.js')) ?>"></script>
<script src="<?= h(sf_hub_asset('js/hub-ribbon.js')) ?>"></script>
<script src="assets/js/ribbon-renderer.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/ribbon.js?v=<?= ASSET_VERSION ?>"></script>
<script src="<?= h(sf_hub_asset('js/hub-split.js')) ?>"></script>
<?php endif; ?>
<script src="assets/js/sf-font-select.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-markup.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-richedit.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-timeline.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-kalender.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-zeitwort.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-datenfeld.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-dyntext.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-signforge.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/editor.js?v=<?= ASSET_VERSION ?>"></script>
<script src="assets/js/sf-keytips-side.js?v=<?= ASSET_VERSION ?>"></script>
<?php $ffStatus = Workspace::status($id, (string)$me['id']); if ($ffStatus !== null): ?>
<script src="assets/js/sf-ff.js?v=<?= ASSET_VERSION ?>"></script>
<script>SfFf.editor(<?= json_encode(['id' => $id, 'csrf' => csrf_token(), 'status' => $ffStatus, 'canEdit' => $canEdit], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>);</script>
<?php endif; ?>
<?php endif; // canEdit-Verzweigung Modals/Skripte ?>
<?php $sfStatusFile = is_array($ffStatus ?? null) ? (string)($ffStatus['name'] ?? '') : ''; require __DIR__ . '/includes/statusbar.php'; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
