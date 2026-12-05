<?php
class RedevelopmentStudy extends BaseDBObject
{
	var $fields = [
		'STUDYID',
		'date',
		'filename',
		'type',
		'title',
	];

	var $virtual_fields = ['lots', 'label'];

	const DB_KEY = 'STUDYID';
	const DB_TABLE = 'redevelopment_study';

	public function __construct($params=[])
	{
		if (isset($params['filename']))
		{
			$this->construct_by_column('filename', $params['filename']);
			return;
		}
		parent::__construct($params);
	}

	public function get($offset)
	{
		if ($offset == 'lots')
		{
			return RedevelopmentStudyLot::getByStudy($this['STUDYID']);
		}
		if ($offset == 'label')
		{
			if ($this['type'] == 'plan')
				return 'Plan';
			return stripos($this['filename'], 'addendum') !== false ? 'Addendum' : 'Study';
		}
		return parent::get($offset);
	}

	public function getLink(): string
	{
		// plans are stored as YEAR/filename under redevelopment_plans
		if ($this['type'] == 'plan')
			return '/files/redevelopment_plans/'.$this['filename'];
		return '/files/redevelopment/'.basename($this['filename']);
	}

	public function getExifTitle(): string
	{
		if ($this['type'] == 'plan')
			return 'Piscataway, New Jersey '.($this['title'] ?: 'redevelopment plan');
		return 'Piscataway, New Jersey area in need of redevelopment study';
	}

	/**
	*	Pull title, date and block/lot/address from a redevelopment plan's cover page text (pdftotext).
	*	Covers look like: "30 Knightsbridge Road / Redevelopment Plan / Block 6201 Lot 4.02 / ... / August 10, 2026"
	*	or list multiple sites as "1791 South Second Street (Block 201 Lot 1.01)".
	*/
	public static function parsePlanCover(string $text): array
	{
		$lines = array_values(array_filter(array_map('trim', explode("\n", $text)), 'strlen'));
		$text = implode("\n", $lines);

		$title = null;
		foreach (array_slice($lines, 0, 5) as $i => $line)
		{
			if (stripos($line, 'redevelopment plan') !== false)
			{
				$title = implode(' ', array_slice($lines, 0, $i + 1));
				break;
			}
		}

		$date = null;
		if (preg_match('/(January|February|March|April|May|June|July|August|September|October|November|December)\s+\d{1,2},\s+\d{4}/', $text, $m))
			$date = date('Y-m-d', strtotime($m[0]));

		// single-site plans only name the address in the title
		$title_address = ($title && preg_match('/^\d+\s/', $title)) ? trim(preg_replace('/\s*Redevelopment Plan.*$/i', '', $title)) : '';

		$lots = [];
		preg_match_all('/^(?:(\d+\s[^(\n]+?)\s*\()?Block\s+([\d.]+),?\s+Lots?\s+([\d.]+)/mi', $text, $matches, PREG_SET_ORDER);
		foreach ($matches as $match)
		{
			$lots[] = [
				'block'          => $match[2],
				'lot'            => $match[3],
				'street_address' => $match[1] ?: $title_address,
			];
		}

		return ['title' => $title, 'date' => $date, 'lots' => $lots];
	}

	public static function getAll(): array
	{
		global $db;
		$res = $db->Execute('
			select *
			from redevelopment_study
			order by date DESC
		');
		$studies = [];
		foreach ($res as $cur)
		{
			$studies[] = new RedevelopmentStudy(['record' => $cur]);
		}

		return $studies;
	}
}
