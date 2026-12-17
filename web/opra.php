<?php
require(__DIR__.'/../init.php');

if (!hasEditAuth())
{
	http_response_code(403);
	die('Access Denied');
}

$fields = OpraRequest::lastFields();
$fields['request'] = '';

if (($_POST['action'] ?? '') == 'update')
{
	$req = new OpraRequest(['OPRAID' => (int)($_POST['OPRAID'] ?? 0)]);
	if (!$req->isInitialized() || !in_array($_POST['status'] ?? '', OpraRequest::STATUSES, true))
	{
		displayError('Unknown request or status', '/opra.php');
	}
	else if ($req->set(['status' => $_POST['status'], 'notes' => trim($_POST['notes'] ?? '')]) || !$req->error)
	{
		displaySuccess('Updated request #'.$req['OPRAID'], '/opra.php');
	}
	else
	{
		displayError('Update failed: '.$req->error, '/opra.php');
	}
}

if (($_POST['action'] ?? '') == 'submit')
{
	[$fields, $error] = OpraRequest::cleanInput($_POST);
	if (!$error)
	{
		[$req, $error] = OpraRequest::submit($fields, $_POST['signature_image'] ?? '');
		if (!$error)
		{
			displaySuccess('Submitted, reference number '.($req['reference_number'] ?? '?').' (request '.$req['request_id'].')', '/opra.php');
		}
		$error .= ' — saved locally as #'.($req['OPRAID'] ?? '?');
	}
	// fall through and redisplay with what was typed
}

$requestors = array_map(fn($r) => $r['first_name'].' '.$r['last_name'], OpraRequest::requestors());
if (!$requestors)
{
	$error = 'No requestors configured: define OPRA_REQUESTORS in config.php';
}

displayPage('opra.html', [
	'fields'   => $fields,
	'requestors' => $requestors,
	'choices'  => OpraRequest::CHOICES,
	'statuses' => OpraRequest::STATUSES,
	'requests' => OpraRequest::getAll(),
	'error_message' => $error ?? '',
]);
