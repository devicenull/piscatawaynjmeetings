<?php
require_once(__DIR__.'/../init.php');

define('BASEURL', 'https://piscatawaynjmeetings.com');

/**
*	Import files into the relevant object types
*/
$vbr_recordings = [];
foreach (getDirContents(__DIR__.'/../web/files') as $cur)
{
	$cleanpath = str_replace(__DIR__.'/../web', '', $cur);

	// these are imported elsewhere
	if (stripos($cleanpath, 'piscataway_youtube') !== false)
	{
		continue;
	}

	$fileinfo = explode('/', $cleanpath);
	$details = pathinfo($cleanpath);
	// campaign files are currently stored in year subdirectories,
	// make sure they get handled properly
	// ex: /home/piscataway/web/files/campaign/2021/PDO Report 2021-04-14 R-3.pdf
	if (count($fileinfo) == 8)
	{
		$parentdirectory = basename($fileinfo[5]);
	}
	else
	{
		$parentdirectory = basename($details['dirname']);
	}

	$filebasename = $details['filename'];
	$extension = $details['extension'];

	switch ($parentdirectory)
	{
		case 'newsletter':
			$newsletter = new Newsletter(['filename' => basename($cleanpath)]);
			if (!$newsletter->isInitialized())
			{
				echo "Adding newsletter {$cleanpath}\n";
				$newsletter->add([
					'filename' => basename($cleanpath),
				]);
				if ($extension == 'pdf')
				{
					ocrPDF($cur);
				}
				setExifMetadata($cleanpath, $newsletter->getExifTitle());
				IndexNow::submitURL(BASEURL.$newsletter->getLink());
			}
		break;

		case 'bids':
			$bid = new Bid(['filename' => basename($cleanpath)]);
			if (!$bid->isInitialized())
			{
				echo "Adding bid {$cleanpath}\n";
				$bid->add([
					'filename' => basename($cleanpath),
				]);

				if ($extension == 'pdf')
				{
					ocrPDF($cur);
				}

				setExifMetadata($cleanpath, $bid->getExifTitle());
				IndexNow::submitURL(BASEURL.$bid->getLink());
			}
		break;

		case 'council':
		case 'planning':
		case 'zoning':
		case 're-warding':
		case 'ems':
		case 'ethics':
			if (preg_match('/\.(revai|whisperx|peaks)\.json$/', basename($cleanpath)))
				continue 2;

			if (!preg_match_all('/^[0-9]+\\-[0-9]+\\-[0-9]+$/i', $filebasename))
			{
				echo "Invalid file format: $cleanpath\n";
				continue 2;
			}

			$meeting = new Meeting([
				'type' => $parentdirectory,
				'date' => $filebasename,
			]);
			if (!$meeting->isInitialized())
			{
				if (!$meeting->add([
					'type' => $parentdirectory,
					'date' => $filebasename,
				]))
				{
					echo "Unable to add meeting: ".$meeting->error()."\n";
					continue 2;
				}
				else
				{
					echo "auto-added ".$meeting['MEETINGID'];

					$meeting = new Meeting(['MEETINGID' => $meeting['MEETINGID']]);
				}
			}
			if (!$meeting->hasHappened())
			{
				continue 2;
			}

			$link = $meeting->getLink('minutes');
			if ($link != '' && $meeting['minutes_available'] == 'no')
			{
				$meeting->set(['minutes_available' => 'yes', 'minutes_filetype' => pathinfo(__DIR__.'/../web/'.$link, PATHINFO_EXTENSION)]);
				echo $meeting['type']."\t".$meeting['date']."\t"."minutes: yes\t";

				if (str_ends_with($link, '.pdf'))
				{
					ocrPDF(__DIR__.'/../web/'.$link);
					setExifMetadata(__DIR__.'/../web/'.$link, $meeting->getExifTitle('minutes'));
				}

				IndexNow::submitURL(BASEURL.'/'.$meeting['type'].'/meeting/'.explode(' ', $meeting['date'])[0]);
			}

			if ($link != '' && str_ends_with($link, '.pdf')
				&& in_array($parentdirectory, ['council', 'planning', 'zoning']) && empty($meeting['metadata']))
			{
				parseMinutes($parentdirectory, __DIR__.'/../web/'.$link);
				// Parser runs in a subprocess; re-fetch to see if it wrote metadata.
				// If still empty (no cases found), mark as attempted so we skip next run.
				$meeting = new Meeting(['MEETINGID' => $meeting['MEETINGID']]);
				if (empty($meeting['metadata'])) {
					$meeting->set(['metadata' => '[]']);
				}
			}

			$link = $meeting->getLink('recording');
			if ($link != '' && $meeting['recording_available'] == 'no')
			{
				// Browsers seek VBR MP3s by guessing from the average bitrate, which drifts
				// tens of seconds from the transcript timestamps on long meetings.
				// Left as recording_available=no so it's re-checked once replaced with CBR.
				if (isVBRMP3(__DIR__.'/../web/'.$link))
				{
					$vbr_recordings[] = $link;
					continue 2;
				}
				$meeting->set(['recording_available' => 'yes', 'recording_filetype' => pathinfo(__DIR__.'/../web/'.$link, PATHINFO_EXTENSION)]);
				echo $meeting['type']."\t".$meeting['date']."\t"."recording: yes\n";
				$known_files[] = $link;
				setMP3Metadata(__DIR__.'/../web/'.$link, $meeting->getExifTitle('recording'));

				IndexNow::submitURL(BASEURL.'/'.$meeting['type'].'/meeting/'.explode(' ', $meeting['date'])[0]);
			}

			if ($meeting->getLink('transcript') != '' && $meeting['transcript_available'] == 'no')
			{
				IndexNow::submitURL(BASEURL.'/'.$meeting['type'].'/meeting/'.explode(' ', $meeting['date'])[0]);
			}
		break;

		case 'redevelopment':
			if (!preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})-/', $filebasename, $m))
			{
				echo "Invalid file name format (expected YYYY-MM-DD-description): $cleanpath\n";
				continue 2;
			}

			$study = new RedevelopmentStudy(['filename' => basename($cleanpath)]);
			if (!$study->isInitialized())
			{
				echo "Adding redevelopment study {$cleanpath} -- block/lot/address must be entered manually\n";
				$study->add([
					'date'     => $m[1],
					'filename' => basename($cleanpath),
				]);

				if ($extension == 'pdf')
				{
					ocrPDF($cur);
				}

				setExifMetadata($cleanpath, $study->getExifTitle());
				IndexNow::submitURL(BASEURL.$study->getLink());
			}
		break;

		case 'redevelopment_plans':
			// stored in year subdirectories: redevelopment_plans/2026/<whatever the township named it>.pdf
			$filename = basename($fileinfo[6]).'/'.basename($cleanpath);
			$plan = new RedevelopmentStudy(['filename' => $filename]);
			if ($plan->isInitialized() || $extension != 'pdf')
				continue 2;

			$cover = shell_exec('pdftotext -q -l 1 '.escapeshellarg($cur).' - 2>/dev/null') ?? '';
			if (trim($cover) == '')
			{
				ocrPDF($cur);
				$cover = shell_exec('pdftotext -q -l 1 '.escapeshellarg($cur).' - 2>/dev/null') ?? '';
			}
			$parsed = RedevelopmentStudy::parsePlanCover($cover);

			echo "Adding redevelopment plan {$cleanpath}: ".($parsed['title'] ?? 'NO TITLE FOUND').', '.count($parsed['lots'])." lot(s)\n";
			if (!$plan->add([
				'type'     => 'plan',
				'date'     => $parsed['date'] ?? basename($fileinfo[6]).'-01-01',
				'filename' => $filename,
				'title'    => $parsed['title'],
			]))
			{
				echo "Unable to add redevelopment plan: ".$plan->error()."\n";
				continue 2;
			}
			foreach ($parsed['lots'] as $lot)
			{
				(new RedevelopmentStudyLot())->add($lot + ['STUDYID' => $plan['STUDYID']]);
			}

			setExifMetadata($cur, $plan->getExifTitle());
			IndexNow::submitURL(BASEURL.$plan->getLink());
		break;

		case 'campaign':
			if (count($fileinfo) == 7)
			{
				// these are some scratch files
				continue 2;
			}
			// CSVs are the contribution/expenditure exports from scripts/fetch_campaign_reports.php
			$campaign_type = $extension == 'csv' ? 'summary_data' : 'finance_statement';
			$campaignfile = new CampaignFile([
				'type'     => $campaign_type,
				'filename' => $filebasename.'.'.$extension,
			]);

			if (!$campaignfile->isInitialized())
			{
				$campaignfile->add([
					'type'     => $campaign_type,
					'year'     => basename($fileinfo[6]),
					'filename' => $filebasename.'.'.$extension,
				]);

				if ($extension == 'pdf')
				{
					ocrPDF($cur);
				}

				IndexNow::submitURL(BASEURL.$campaignfile->getLink());
			}
			// fetch_campaign_reports.php re-downloads CSVs as new reports are filed, so always reload them
			if ($extension == 'csv')
			{
				$campaignfile->importCSV($cur);
			}
		break;

		case 'opra':
			// response documents, one directory per request named for its reference number: opra/OPRA-2026-02524/<file>.pdf
			$reference = basename($fileinfo[6]);
			$req = new OpraRequest();
			if (!$req->construct_by_column('reference_number', $reference))
			{
				echo "No OPRA request with reference number {$reference} for {$cleanpath}\n";
				continue 2;
			}
			$files = json_decode($req['response_files'] ?? '', true) ?: [];
			if (!in_array(basename($cleanpath), $files, true))
			{
				$files[] = basename($cleanpath);
				sort($files);
				echo "Adding OPRA response {$cleanpath}\n";
				$req->set(['response_files' => json_encode($files)]);
				if ($extension == 'pdf')
				{
					ocrPDF($cur);
				}
			}
		break;

		case 'insidernj':
		case 'tapinto':
		case 'ymca plans':
			// article archives / loose plan files, not imported into the database
		break;

		default:
			if (in_array($parentdirectory, array_keys(MiscFile::TYPE_DESCRIPTION)))
			{
				if (!preg_match_all('/^[0-9]+\\-[0-9]+\\-[0-9]+$/i', $filebasename))
				{
					echo "Invalid file name format: $cleanpath\n";
					continue 2;
				}

				$miscfile = new MiscFile([
					'type' => $parentdirectory,
					'date' => $filebasename,
				]);

				if (!$miscfile->isInitialized())
				{
					$miscfile->add([
						'type'      => $parentdirectory,
						'date'      => $filebasename,
						'extension' => $extension,
					]);
					if ($extension == 'pdf')
					{
						ocrPDF($cur);
					}

					IndexNow::submitURL(BASEURL.$miscfile->getLink());
				}

				continue 2;
			}
			else
			{
				echo "Unknown file type: ".$parentdirectory."\n";
			}
		break;
	}
}

if ($vbr_recordings)
{
	echo "\nVBR recordings found (seeking will drift from transcript timestamps). Re-export as constant bitrate MP3:\n";
	echo "\t".implode("\n\t", $vbr_recordings)."\n";
	exit(1);
}

echo "done\n";

function getDirContents($dir, &$results = array())
{
    $files = scandir($dir);

    foreach ($files as $value)
    {
        $path = realpath($dir . DIRECTORY_SEPARATOR . $value);
        if (!is_dir($path))
        {
            $results[] = $path;
        }
        else if ($value != "." && $value != "..")
        {
            getDirContents($path, $results);
        }
    }

    return $results;
}
function ocrPDF(string $filename)
{
	// most posted documents have no text layer... they're printed and scanned back in.  Fix that
	passthru('ocrmypdf --deskew --clean-final --user-words '.escapeshellarg(DICTIONARY_FILE).' '.escapeshellarg($filename).' /tmp/ocr.pdf', $exit_code);
	if ($exit_code == 0)
	{
		copy('/tmp/ocr.pdf', $filename);
		unlink('/tmp/ocr.pdf');
	}
}
// this is a little slow, only call if necessary
function setExifMetadata(string $filename, string $title)
{
	// exiftool doesn't support updating doc files :(
	if (pathinfo($filename, PATHINFO_EXTENSION) == 'doc') return;
	system('/usr/bin/exiftool -overwrite_original -Title='.escapeshellarg($title).' '.escapeshellarg($filename));
}

function setMP3Metadata(string $filename, string $title)
{
	// id3v2 prepends an ID3 tag to anything, which breaks MP4 containers (m4a)
	if (pathinfo($filename, PATHINFO_EXTENSION) != 'mp3')
	{
		setExifMetadata($filename, $title);
		return;
	}
	system('/usr/bin/id3v2 -t '.escapeshellarg($title).' '.escapeshellarg($filename));
}

// LAME/Audacity put a "Xing" tag in the first frame of VBR files and "Info" in CBR ones.
// ponytail: headerless VBR files pass as CBR; scan frame bitrates if one ever turns up.
function isVBRMP3(string $filename): bool
{
	if (pathinfo($filename, PATHINFO_EXTENSION) != 'mp3') return false;
	$fh = fopen($filename, 'rb');
	$head = fread($fh, 10);
	$offset = 0;
	if (str_starts_with($head, 'ID3'))
	{
		// ID3v2 size is 4 syncsafe bytes (7 bits each)
		$offset = 10 + ((ord($head[6]) & 0x7f) << 21 | (ord($head[7]) & 0x7f) << 14 | (ord($head[8]) & 0x7f) << 7 | (ord($head[9]) & 0x7f));
	}
	fseek($fh, $offset);
	$frame = fread($fh, 4096);
	fclose($fh);
	return str_contains($frame, 'Xing');
}

function parseMinutes(string $boardType, string $pdfPath): void
{
	if ($boardType === 'council') {
		$script = __DIR__.'/parse_council_minutes.php';
	} elseif (in_array($boardType, ['planning', 'zoning'])) {
		$script = __DIR__.'/parse_zoning_minutes.php';
	} else {
		return;
	}
	echo "\nParsing minutes: $pdfPath\n";
	passthru('php '.escapeshellarg($script).' '.escapeshellarg($pdfPath), $exit_code);
	if ($exit_code !== 0) {
		echo "Warning: minute parser exited with code $exit_code for $pdfPath\n";
	}
}
