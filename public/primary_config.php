<?php

/**
 * Configure Primary: the account's primaries on the left, the selected one on the right. Adding
 * prefills from an OpenEMR facility or provider, and saving can also update the primary's lab
 * routes on DORN. Design: DornApi docs/superpowers/specs/2026-12-01-configure-primary-design.md.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 *
 * @author    Brad Sharp <brad.sharp@claimrev.com>
 * @author    Jerry Padgett <sjpadgett@gmail.com>
 * @copyright Copyright (c) 2022-2026 Brad Sharp <brad.sharp@claimrev.com>
 * @copyright Copyright (c) 2024-2025 Jerry Padgett <sjpadgett@gmail.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once __DIR__ . "/../../../../globals.php";

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Core\Header;
use OpenEMR\Modules\Dorn\ConnectorApi;
use OpenEMR\Modules\Dorn\CsrfHelper;
use OpenEMR\Modules\Dorn\DisplayHelper;
use OpenEMR\Modules\Dorn\models\CustomerPrimaryInfoView;
use OpenEMR\Modules\Dorn\models\PrimaryRoutesResponse;
use OpenEMR\Modules\Dorn\models\PrimaryRoutesUpdateResponse;
use OpenEMR\Modules\Dorn\models\PrimaryRouteUpdateResult;
use OpenEMR\Modules\Dorn\PrimaryFieldRules;
use OpenEMR\Modules\Dorn\PrimaryFormMapper;
use OpenEMR\Modules\Dorn\PrimaryRouteSummary;
use OpenEMR\Modules\Dorn\PrimarySources;

$tab = "Configure Primary";

if (!AclMain::aclCheckCore('admin', 'users')) {
    AccessDeniedHelper::denyWithTemplate("ACL check failed for admin/users: DORN Primary Config", xl("DORN Primary Config"));
}

/** @var array<int, array{level: string, text: string}> $alerts translated text, escaped when shown */
$alerts = [];
/** @var array<string, string> $fieldErrors form field => PrimaryFieldRules::MESSAGES key */
$fieldErrors = [];
/** The primary in the right pane; null shows the "choose one" hint. */
$form = null;
$isNew = false;
$selectedId = '';
/** After a successful save: select the primary with this NPI in the refreshed list. */
$keepNpi = '';
/** The update results to show, after "Also update ... on DORN". */
$updateResponse = null;
/** The box as posted, kept only when the save failed. */
$postedTick = null;
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$noReason = xl("The lab service gave no reason.");

if ($isPost) {
    CsrfHelper::checkCsrfInput(INPUT_POST, dieOnFail: true);
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save') {
        $form = CustomerPrimaryInfoView::loadByPost($_POST);
        $isNew = $form->primaryId === null;
        PrimaryFieldRules::normalize($form);
        $fieldErrors = PrimaryFieldRules::validate($form, $isNew);
        $wantsUpdate = !empty($_POST['update_routes']);
        if ($fieldErrors !== []) {
            $alerts[] = ['level' => 'danger', 'text' => xl("The primary wasn't saved. Fix the marked fields and save again.")];
            $postedTick = $wantsUpdate;
        } else {
            $response = ConnectorApi::savePrimaryInfo($form);
            if (is_object($response) && !empty($response->isSuccess)) {
                $alerts[] = ['level' => 'success', 'text' => xl("The primary was saved.")];
                $keepNpi = (string) $form->npi;
                if (!$isNew && $wantsUpdate) {
                    $updateResponse = PrimaryRoutesUpdateResponse::fromApi(ConnectorApi::updatePrimaryRoutes((string) $form->primaryId));
                    if ($updateResponse->timedOut) {
                        $alerts[] = ['level' => 'warning', 'text' => xl("The primary was saved, but the lab service took too long to answer while updating its lab routes on DORN. Some or all of the routes may still have been updated: reload the page to see the routes table.")];
                    } elseif (!$updateResponse->isSuccess) {
                        $alerts[] = ['level' => 'danger', 'text' => xl("The primary was saved, but its lab routes on DORN weren't updated.") . ' '
                            . ($updateResponse->responseMessage !== '' ? $updateResponse->responseMessage : $noReason)];
                    } else {
                        $outcome = PrimaryRouteSummary::outcome($updateResponse->results);
                        $alerts[] = ['level' => PrimaryRouteSummary::outcomeLevel($outcome), 'text' => sprintf(
                            xl("Lab routes on DORN: %s updated, %s skipped, %s refused."),
                            $outcome['updated'],
                            $outcome['skipped'],
                            $outcome['refused']
                        )];
                    }
                }
                $form = null; // shown again from the refreshed list
            } else {
                $message = is_object($response) && !empty($response->responseMessage) ? (string) $response->responseMessage : $noReason;
                $alerts[] = ['level' => 'danger', 'text' => xl("The primary wasn't saved.") . ' ' . $message];
                $postedTick = $wantsUpdate;
            }
        }
        if ($form !== null && !$isNew) {
            $selectedId = (string) $form->primaryId;
        }
    } elseif ($action === 'delete') {
        $deleteId = trim((string) ($_POST['form_primaryId'] ?? ''));
        $response = $deleteId === '' ? null : ConnectorApi::deletePrimaryInfo($deleteId);
        if (is_object($response) && !empty($response->isSuccess)) {
            $alerts[] = ['level' => 'success', 'text' => xl("The primary was deleted.")];
        } else {
            $message = is_object($response) && !empty($response->responseMessage) ? (string) $response->responseMessage : $noReason;
            $alerts[] = ['level' => 'danger', 'text' => xl("The primary wasn't deleted.") . ' ' . $message];
            $selectedId = $deleteId;
        }
    }
}

// The list: every primary on the account, refreshed on every request.
$listResponse = ConnectorApi::getPrimaryInfos('');
$apiUnreachable = $listResponse === '';
$split = DisplayHelper::splitErrorRows($listResponse);
$apiErrors = $split['errors'];
$primaries = [];
foreach ($split['rows'] as $row) {
    if (is_object($row)) {
        $primaries[] = CustomerPrimaryInfoView::fromApi($row);
    }
}
usort($primaries, fn(CustomerPrimaryInfoView $a, CustomerPrimaryInfoView $b) => strcasecmp($a->primaryName, $b->primaryName));

if ($keepNpi !== '') {
    $selectedId = (string) (PrimaryFormMapper::findByNpi($primaries, $keepNpi)?->primaryId ?? '');
} elseif (!$isPost) {
    $add = (string) ($_GET['add'] ?? '');
    if ($add === 'blank') {
        $form = new CustomerPrimaryInfoView();
        $form->primaryId = null;
        $isNew = true;
    } elseif ($add === 'facility' || $add === 'provider') {
        $sourceId = (int) ($_GET['id'] ?? 0);
        $row = $add === 'facility' ? PrimarySources::facility($sourceId) : PrimarySources::provider($sourceId);
        if ($row === null) {
            $alerts[] = ['level' => 'danger', 'text' => xl("That OpenEMR record wasn't found.")];
        } else {
            $candidate = $add === 'facility'
                ? PrimaryFormMapper::fromFacility($row)
                : PrimaryFormMapper::fromProvider($row, PrimarySources::facility((int) ($row['facility_id'] ?? 0)));
            $existing = PrimaryFormMapper::findByNpi($primaries, (string) $candidate->npi);
            if ($existing !== null) {
                $selectedId = (string) $existing->primaryId;
                $alerts[] = ['level' => 'info', 'text' => sprintf(xl("NPI %s already has a primary, so it is shown instead of a new one."), $candidate->npi)];
            } else {
                $form = $candidate;
                $isNew = true;
            }
        }
    } else {
        $selectedId = trim((string) ($_GET['primaryId'] ?? ''));
    }
}

// The saved row of the selected primary: its route count and last change.
$selected = PrimaryFormMapper::findById($primaries, $selectedId);
if ($form === null && $selectedId !== '') {
    if ($selected === null) {
        if (!$apiUnreachable && $apiErrors === []) {
            $alerts[] = ['level' => 'warning', 'text' => xl("That primary is no longer on this account.")];
        }
        $selectedId = '';
    } else {
        $form = $selected;
        $isNew = false;
    }
}

// The selected primary's routes and what DORN has on them.
$routes = ($form !== null && !$isNew) ? PrimaryRoutesResponse::fromApi(ConnectorApi::getPrimaryRoutes((string) $form->primaryId)) : null;
$routeList = ($routes !== null && $routes->isSuccess) ? $routes->routes : [];
$differing = PrimaryRouteSummary::differingCount($routeList);
$updatable = PrimaryRouteSummary::updatableCount($routeList);
$tickUpdate = $postedTick ?? PrimaryRouteSummary::tickUpdateByDefault($routeList);
$routeCount = $selected?->routeCount ?? (($routes !== null && $routes->isSuccess) ? count($routeList) : null);

$facilities = PrimarySources::facilities();
$providers = PrimarySources::providers();

$csrf = CsrfHelper::collectCsrfToken();
$cleanUrl = $isPost ? 'primary_config.php' . ($selectedId !== '' ? '?primaryId=' . rawurlencode($selectedId) : '') : '';
$fieldLabels = [
    'name' => xl('name'),
    'phone' => xl('phone'),
    'email' => xl('email'),
    'address' => xl('address'),
];
$pageConfig = [
    'messages' => array_map('xl', PrimaryFieldRules::MESSAGES) + [
        'confirmDelete' => xl("Delete this primary? This can't be undone."),
        'differs' => xl("%s differ on DORN"),
    ],
    'comparison' => ($routes !== null && $routes->isSuccess && $form !== null)
        ? ['primaryId' => (string) $form->primaryId, 'differs' => $differing, 'lastModifiedUtc' => (string) ($selected?->lastModifiedUtc ?? '')]
        : null,
    'cleanUrl' => $cleanUrl,
];

/** One text field, marked when it failed a rule. $label is translated; $attributes are literal HTML attributes. */
$renderField = function (string $name, string $label, string $value, bool $required, string $attributes = '') use ($fieldErrors): void {
    $error = $fieldErrors[$name] ?? null;
    ?>
    <div class="form-group">
        <label for="<?php echo attr($name); ?>"><?php echo text($label); ?><?php if ($required) { ?><span class="text-danger"> *</span><?php } ?></label>
        <input type="text" class="form-control<?php echo $error !== null ? ' is-invalid' : ''; ?>" id="<?php echo attr($name); ?>"
               name="<?php echo attr($name); ?>" value="<?php echo attr($value); ?>" aria-describedby="<?php echo attr($name . '_error'); ?>"
               aria-invalid="<?php echo $error !== null ? 'true' : 'false'; ?>" <?php echo $attributes; ?> />
        <div class="invalid-feedback" id="<?php echo attr($name . '_error'); ?>"><?php echo $error !== null ? xlt(PrimaryFieldRules::MESSAGES[$error]) : ''; ?></div>
    </div>
    <?php
};

/** A route's update result, untranslated. */
$resultLabel = function (PrimaryRouteUpdateResult $result): string {
    return match ($result->status) {
        PrimaryRouteUpdateResult::UPDATED => xl('Updated'),
        PrimaryRouteUpdateResult::SKIPPED => xl('Skipped: the route has no DORN route id'),
        PrimaryRouteUpdateResult::REFUSED => $result->dornStatusCode !== null
            ? sprintf(xl('Refused by DORN (HTTP %s)'), $result->dornStatusCode)
            : xl('Refused'),
        default => $result->status !== '' ? $result->status : xl('Unknown'),
    };
};
?>
<!DOCTYPE html>
<html>
<head>
    <?php Header::setupHeader(); ?>
    <title><?php echo xlt("DORN - Configure Primary"); ?></title>
    <style>
        .dorn-picker-list { max-height: 22rem; overflow-y: auto; }
        .dorn-primary-list .list-group-item.active .text-muted { color: inherit !important; }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <div class="col">
            <?php require '../templates/navbar.php'; ?>
        </div>
    </div>
    <div class="row">
        <div class="col">
            <h3><?php echo xlt("DORN - Configure Primary"); ?></h3>
            <?php require '../templates/api_errors.php'; ?>
            <?php foreach ($alerts as $alert) { ?>
                <div class="alert alert-<?php echo attr($alert['level']); ?> my-2" role="<?php echo in_array($alert['level'], ['danger', 'warning'], true) ? 'alert' : 'status'; ?>">
                    <?php echo text($alert['text']); ?>
                </div>
            <?php } ?>
        </div>
    </div>
    <div class="row">
        <!-- Left: the list -->
        <div class="col-md-4 mb-3">
            <p class="small">
                <?php echo xlt("A primary is the practice or provider that orders. The lab knows it by NPI, and each lab route belongs to one."); ?>
            </p>
            <div class="mb-2">
                <button type="button" class="btn btn-primary btn-sm" id="dornPickerToggle" aria-expanded="false" aria-controls="dornPicker">
                    <?php echo xlt("+ Add from OpenEMR"); ?>
                </button>
                <a class="btn btn-secondary btn-sm" href="primary_config.php?add=blank"><?php echo xlt("Add blank"); ?></a>
            </div>
            <div id="dornPicker" class="card mb-2" hidden>
                <div class="card-body p-2">
                    <input type="search" class="form-control form-control-sm mb-2" id="dornPickerFilter"
                           placeholder="<?php echo xla("Filter by name or NPI"); ?>" aria-label="<?php echo xla("Filter by name or NPI"); ?>" />
                    <div class="dorn-picker-list">
                        <h6 class="mt-1"><?php echo xlt("Facilities"); ?></h6>
                        <div class="list-group list-group-flush mb-2">
                            <?php foreach ($facilities as $facility) {
                                $npi = trim((string) ($facility['facility_npi'] ?? ''));
                                $name = trim((string) ($facility['name'] ?? ''));
                                ?>
                                <a class="list-group-item list-group-item-action py-1"
                                   href="primary_config.php?add=facility&amp;id=<?php echo attr_url((string) $facility['id']); ?>"
                                   data-filter="<?php echo attr(strtolower($name . ' ' . $npi)); ?>">
                                    <?php echo text($name); ?>
                                    <?php if (!empty($facility['billing_location'])) { ?><span class="badge badge-info"><?php echo xlt("billing"); ?></span><?php } ?>
                                    <br /><small class="text-muted"><?php echo xlt("NPI"); ?> <?php echo text($npi); ?></small>
                                    <?php if (PrimaryFormMapper::findByNpi($primaries, $npi) !== null) { ?><span class="badge badge-secondary"><?php echo xlt("has a primary"); ?></span><?php } ?>
                                </a>
                            <?php } ?>
                            <?php if ($facilities === []) { ?><p class="small text-muted mb-1"><?php echo xlt("No facility has an NPI."); ?></p><?php } ?>
                        </div>
                        <h6><?php echo xlt("Providers"); ?></h6>
                        <div class="list-group list-group-flush">
                            <?php foreach ($providers as $provider) {
                                $npi = trim((string) ($provider['npi'] ?? ''));
                                $name = PrimaryFormMapper::providerName($provider);
                                ?>
                                <a class="list-group-item list-group-item-action py-1"
                                   href="primary_config.php?add=provider&amp;id=<?php echo attr_url((string) $provider['id']); ?>"
                                   data-filter="<?php echo attr(strtolower($name . ' ' . $npi)); ?>">
                                    <?php echo text($name); ?>
                                    <br /><small class="text-muted"><?php echo xlt("NPI"); ?> <?php echo text($npi); ?></small>
                                    <?php if (PrimaryFormMapper::findByNpi($primaries, $npi) !== null) { ?><span class="badge badge-secondary"><?php echo xlt("has a primary"); ?></span><?php } ?>
                                </a>
                            <?php } ?>
                            <?php if ($providers === []) { ?><p class="small text-muted mb-1"><?php echo xlt("No active provider has an NPI."); ?></p><?php } ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="list-group dorn-primary-list">
                <?php foreach ($primaries as $primary) {
                    $id = (string) $primary->primaryId;
                    $isSelected = $id !== '' && strcasecmp($id, $selectedId) === 0;
                    $knownDiffers = $isSelected && $routes !== null && $routes->isSuccess ? $differing : 0;
                    ?>
                    <a class="list-group-item list-group-item-action<?php echo $isSelected ? ' active' : ''; ?>"
                       href="primary_config.php?primaryId=<?php echo attr_url($id); ?>"<?php echo $isSelected ? ' aria-current="true"' : ''; ?>>
                        <div class="font-weight-bold"><?php echo text($primary->primaryName); ?></div>
                        <small class="text-muted">
                            <?php echo xlt("NPI"); ?> <?php echo text($primary->npi); ?>
                            <?php if ($primary->routeCount !== null) { ?>
                                &middot; <?php echo text(sprintf($primary->routeCount === 1 ? xl("%s route") : xl("%s routes"), $primary->routeCount)); ?>
                            <?php } ?>
                        </small>
                        <span class="badge badge-warning ml-1" data-differs-for="<?php echo attr($id); ?>"
                              data-last-modified="<?php echo attr((string) ($primary->lastModifiedUtc ?? '')); ?>"<?php echo $knownDiffers > 0 ? '' : ' hidden'; ?>>
                            <?php echo $knownDiffers > 0 ? text(sprintf(xl("%s differ on DORN"), $knownDiffers)) : ''; ?>
                        </span>
                    </a>
                <?php } ?>
            </div>
            <?php if ($primaries === [] && !$apiUnreachable && $apiErrors === []) { ?>
                <p class="text-muted mt-2"><?php echo xlt("No primaries yet. Add one from OpenEMR, or add a blank one."); ?></p>
            <?php } ?>
        </div>

        <!-- Right: the selected primary -->
        <div class="col-md-8 mb-3">
            <?php if ($form === null) { ?>
                <div class="card"><div class="card-body text-muted"><?php echo xlt("Choose a primary on the left, or add one."); ?></div></div>
            <?php } else { ?>
                <div class="card">
                    <div class="card-body">
                        <h4><?php echo $isNew ? xlt("New primary") : text($form->primaryName); ?></h4>

                        <?php if ($updateResponse !== null && $updateResponse->results !== []) { ?>
                            <h5 class="mt-3"><?php echo xlt("Update on DORN"); ?></h5>
                            <table class="table table-sm">
                                <thead><tr>
                                    <th scope="col"><?php echo xlt("Lab"); ?></th>
                                    <th scope="col"><?php echo xlt("Account"); ?></th>
                                    <th scope="col"><?php echo xlt("Result"); ?></th>
                                    <th scope="col"><?php echo xlt("DORN's reason"); ?></th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($updateResponse->results as $result) { ?>
                                    <tr class="<?php echo $result->status === PrimaryRouteUpdateResult::UPDATED ? '' : 'table-warning'; ?>">
                                        <td><?php echo text($result->labName); ?></td>
                                        <td><?php echo text($result->labAccountNumber); ?></td>
                                        <td><?php echo text($resultLabel($result)); ?></td>
                                        <td><?php echo text($result->message); ?></td>
                                    </tr>
                                <?php } ?>
                                </tbody>
                            </table>
                        <?php } ?>

                        <form method="post" action="primary_config.php" id="dornPrimaryForm" novalidate data-is-new="<?php echo $isNew ? '1' : '0'; ?>">
                            <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                            <input type="hidden" name="action" value="save" />
                            <input type="hidden" name="form_primaryId" value="<?php echo attr((string) ($form->primaryId ?? '')); ?>" />
                            <?php if ($isNew) {
                                $renderField('form_npi', xl('NPI'), (string) $form->npi, true, 'maxlength="10" inputmode="numeric" autocomplete="off"');
                            } else { ?>
                                <div class="form-group">
                                    <span class="d-block font-weight-bold"><?php echo xlt("NPI"); ?></span>
                                    <span><?php echo text($form->npi); ?></span>
                                    <small class="form-text text-muted"><?php echo xlt("An NPI can't be changed. To use another, delete this primary and add a new one."); ?></small>
                                    <input type="hidden" name="form_npi" value="<?php echo attr((string) $form->npi); ?>" />
                                </div>
                            <?php } ?>
                            <?php $renderField('form_name', xl('Name'), (string) $form->primaryName, true, 'maxlength="100"'); ?>
                            <div class="form-row">
                                <div class="col-sm-6"><?php $renderField('form_phone', xl('Phone'), (string) $form->primaryPhone, true, 'inputmode="tel"'); ?></div>
                                <div class="col-sm-6"><?php $renderField('form_email', xl('Email'), (string) $form->primaryEmail, true, 'inputmode="email" autocomplete="off"'); ?></div>
                            </div>
                            <?php $renderField('form_address1', xl('Address 1'), (string) $form->primaryAddress1, true); ?>
                            <?php $renderField('form_address2', xl('Address 2'), (string) $form->primaryAddress2, false); ?>
                            <div class="form-row">
                                <div class="col-sm-6"><?php $renderField('form_city', xl('City'), (string) $form->primaryCity, true); ?></div>
                                <div class="col-sm-2"><?php $renderField('form_state', xl('State'), (string) $form->primaryState, true, 'maxlength="2" autocapitalize="characters" autocomplete="off" style="text-transform: uppercase;"'); ?></div>
                                <div class="col-sm-4"><?php $renderField('form_zip', xl('ZIP'), (string) $form->primaryZipCode, true, 'maxlength="10" inputmode="numeric"'); ?></div>
                            </div>
                            <?php if (!$isNew && $updatable > 0) { ?>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" id="update_routes" name="update_routes" value="1"<?php echo $tickUpdate ? ' checked' : ''; ?> />
                                    <label class="form-check-label" for="update_routes">
                                        <?php echo $updatable === 1
                                            ? xlt("Also update the lab route on DORN")
                                            : text(sprintf(xl("Also update the %s lab routes on DORN"), $updatable)); ?>
                                    </label>
                                    <?php if ($differing > 0) { ?>
                                        <small class="form-text text-muted"><?php echo text(sprintf(xl("%s of them differ on DORN now."), $differing)); ?></small>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                            <button type="submit" class="btn btn-primary"><?php echo xlt("Save"); ?></button>
                            <a class="btn btn-link" href="primary_config.php<?php echo $isNew ? '' : '?primaryId=' . attr_url((string) $form->primaryId); ?>"><?php echo xlt("Cancel"); ?></a>
                        </form>

                        <?php if (!$isNew) { ?>
                            <form method="post" action="primary_config.php" id="dornDeleteForm" class="mt-2">
                                <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrf); ?>" />
                                <input type="hidden" name="action" value="delete" />
                                <input type="hidden" name="form_primaryId" value="<?php echo attr((string) $form->primaryId); ?>" />
                                <?php if ($routeCount !== null && $routeCount > 0) { ?>
                                    <button type="submit" class="btn btn-outline-danger btn-sm" disabled><?php echo xlt("Delete"); ?></button>
                                    <small class="text-muted"><?php echo text(sprintf($routeCount === 1 ? xl("used by %s route") : xl("used by %s routes"), $routeCount)); ?></small>
                                <?php } else { ?>
                                    <button type="submit" class="btn btn-outline-danger btn-sm"><?php echo xlt("Delete"); ?></button>
                                <?php } ?>
                            </form>

                            <h5 class="mt-4"><?php echo xlt("Lab routes"); ?></h5>
                            <?php if ($routes === null || $routes->unreachable) { ?>
                                <div class="alert alert-danger" role="alert"><?php echo xlt("Couldn't load this primary's lab routes. Check the Connectivity tab; details are in the OpenEMR error log."); ?></div>
                            <?php } elseif (!$routes->isSuccess) { ?>
                                <div class="alert alert-danger" role="alert"><?php echo $routes->responseMessage !== '' ? text($routes->responseMessage) : xlt("The lab service couldn't list this primary's lab routes."); ?></div>
                            <?php } elseif ($routeList === []) { ?>
                                <p class="text-muted"><?php echo xlt("No lab route uses this primary yet. Create one on the Lab Setup tab."); ?></p>
                            <?php } else { ?>
                                <table class="table table-sm">
                                    <thead><tr>
                                        <th scope="col"><?php echo xlt("Lab"); ?></th>
                                        <th scope="col"><?php echo xlt("Account"); ?></th>
                                        <th scope="col"><?php echo xlt("Status"); ?></th>
                                        <th scope="col"><?php echo xlt("On DORN"); ?></th>
                                    </tr></thead>
                                    <tbody>
                                    <?php foreach ($routeList as $route) {
                                        $described = PrimaryRouteSummary::describe($route);
                                        ?>
                                        <tr>
                                            <td><?php echo text($route->labName); ?></td>
                                            <td><?php echo text($route->labAccountNumber); ?></td>
                                            <td><?php echo text($route->routeStatus); ?></td>
                                            <td>
                                                <?php if ($described['kind'] === PrimaryRouteSummary::MATCHES) { ?>
                                                    <span class="text-success">&#10003; <?php echo xlt("matches DORN"); ?></span>
                                                <?php } elseif ($described['kind'] === PrimaryRouteSummary::DIFFERS) {
                                                    $labels = array_map(fn(string $field) => $fieldLabels[$field] ?? $field, $described['fields']);
                                                    $dornHas = [];
                                                    foreach (PrimaryRouteSummary::dornValues($route) as $field => $value) {
                                                        $dornHas[] = ($fieldLabels[$field] ?? $field) . ': ' . $value;
                                                    }
                                                    ?>
                                                    <span class="text-warning" title="<?php echo attr(xl("DORN has") . ' ' . implode('; ', $dornHas)); ?>">
                                                        <?php echo xlt("DORN has a different"); ?> <?php echo text(implode(' / ', $labels)); ?>
                                                    </span>
                                                <?php } else { ?>
                                                    <span class="text-muted" title="<?php echo attr($route->dornError); ?>"><?php echo xlt("couldn't check DORN"); ?></span>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                    </tbody>
                                </table>
                                <?php if (!$routes->dornChecked) { ?>
                                    <small class="text-muted"><?php echo xlt("DORN couldn't be read for every route, so this comparison is incomplete."); ?></small>
                                <?php } ?>
                            <?php } ?>
                        <?php } ?>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
    <div class="row">
        <div class="col">
            <?php require '../templates/contact.php'; ?>
        </div>
    </div>
</div>
<script>
    window.DornPrimaryConfig = <?php echo json_encode($pageConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
</script>
<script src="js/primary_config.js?v=<?php echo attr_url((string) filemtime(__DIR__ . '/js/primary_config.js')); ?>"></script>
</body>
</html>
