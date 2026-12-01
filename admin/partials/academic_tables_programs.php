<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);


$programTabLabels = ['majors' => 'Majors', 'minors' => 'Minors', 'create' => 'Create Program', 'requirements' => 'Manage Requirements'];
$programSortURL = static function (string $type, string $key): string {
	$query = $_GET;
	$query['tab'] = 'programs';
	$query['program_tab'] = $type === 'major' ? 'majors' : 'minors';
	$sortKey = $type . '_sort';
	$directionKey = $type . '_direction';
	$currentSort = get_str($sortKey, 20);
	$currentDirection = strtolower(get_str($directionKey, 4)) === 'desc' ? 'desc' : 'asc';
	$query[$sortKey] = $key;
	$query[$directionKey] = ($currentSort === $key && $currentDirection === 'asc') ? 'desc' : 'asc';
	$query[$type . '_page'] = 1;
	return 'academic.php?' . http_build_query($query);
};
$programSortHeading = static function (string $type, string $key, string $label) use ($programSortURL): string {
	$currentSort = get_str($type . '_sort', 20);
	$currentDirection = strtolower(get_str($type . '_direction', 4)) === 'desc' ? 'desc' : 'asc';
	$indicator = $currentSort === $key ? ($currentDirection === 'asc' ? ' ↑' : ' ↓') : ' ↕';
	return '<a class="ac-sort-button" href="' . e($programSortURL($type, $key)) . '">' . e($label) . '<span class="ac-sort-indicator" aria-hidden="true">' . $indicator . '</span></a>';
};
$programPagination = static function (string $type, array $list): string {
	if ($list['pages'] <= 1) return '';
	$query = $_GET;
	$query['tab'] = 'programs';
	$query['program_tab'] = $type === 'major' ? 'majors' : 'minors';
	$pageKey = $type . '_page';
	$makeURL = static function (int $page) use ($query, $pageKey): string { $q = $query; $q[$pageKey] = $page; return 'academic.php?' . http_build_query($q); };
	$html = '<nav class="ac-pagination ac-program-pagination" aria-label="' . ucfirst($type) . ' pages"><a class="ac-page-link" href="' . e($makeURL(max(1, $list['page'] - 1))) . '" aria-label="Previous page"' . ($list['page'] <= 1 ? ' aria-disabled="true" tabindex="-1"' : '') . '>Previous</a><div class="ac-pages">';
	$pages = [1, $list['pages']];
	for ($p = max(1, $list['page'] - 1); $p <= min($list['pages'], $list['page'] + 1); $p++) $pages[] = $p;
	$pages = array_values(array_unique($pages)); sort($pages);
	$previous = 0;
	foreach ($pages as $page) {
		if ($previous > 0 && $page - $previous > 1) $html .= '<span class="ac-page-ellipsis" aria-hidden="true">…</span>';
		$html .= '<a class="ac-page-link' . ($page === $list['page'] ? ' active' : '') . '" href="' . e($makeURL($page)) . '"' . ($page === $list['page'] ? ' aria-current="page"' : '') . '>' . $page . '</a>';
		$previous = $page;
	}
	$html .= '</div><a class="ac-page-link" href="' . e($makeURL(min($list['pages'], $list['page'] + 1))) . '" aria-label="Next page"' . ($list['page'] >= $list['pages'] ? ' aria-disabled="true" tabindex="-1"' : '') . '>Next</a></nav>';
	return $html;
};
?>
<section class="ac-program-workspace" aria-labelledby="ac-program-workspace-title">
	<div class="ac-program-workspace-title"><span class="ac-program-caret" aria-hidden="true">▾</span><h3 id="ac-program-workspace-title">Manage Programs &amp; Requirements</h3></div>
	<nav class="ac-program-tabs" role="tablist" aria-label="Program management">
		<?php foreach ($programTabLabels as $key => $label): ?>
			<button type="button" role="tab" id="ac-program-tab-<?= e($key) ?>" aria-controls="ac-program-panel-<?= e($key) ?>" data-program-tab-button="<?= e($key) ?>" aria-selected="<?= $programTab === $key ? 'true' : 'false' ?>" tabindex="<?= $programTab === $key ? '0' : '-1' ?>" class="<?= $programTab === $key ? 'active' : '' ?>"><?= e($label) ?></button>
		<?php endforeach; ?>
	</nav>
	<section class="ac-program-pane" id="ac-program-panel-majors" role="tabpanel" aria-labelledby="ac-program-tab-majors" data-program-panel="majors" <?= $programTab !== 'majors' ? 'hidden' : '' ?>>
		<div class="ac-program-pane-heading"><h3>Majors <span>(<?= number_format($majorList['total']) ?>)</span></h3>
			<?php if ($isFullAccess): ?><button type="button" class="ac-primary" data-program-create="major">＋ Add Major</button><?php endif; ?>
		</div>
		<form method="get" action="academic.php" class="ac-program-filters" role="search" aria-label="Search majors">
			<input type="hidden" name="tab" value="programs"><input type="hidden" name="program_tab" value="majors">
			<label class="sr-only" for="ac-major-search">Search major ID, name, or department</label><input type="search" id="ac-major-search" name="major_q" value="<?= e($majorSearch) ?>" placeholder="Search majors by ID, name, or department">
			<label class="sr-only" for="ac-major-department">Filter majors by department</label><select id="ac-major-department" name="major_department"><option value="0">All departments</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['dept_ID']) ?>" <?= $majorDepartment === (int) $department['dept_ID'] ? 'selected' : '' ?>><?= e($department['dept_Name']) ?></option><?php endforeach; ?></select>
			<button type="submit" class="ac-primary">Search</button><a class="ac-cancel-button" href="academic.php?tab=programs&program_tab=majors">Reset</a>
		</form>
		<div class="ac-table-shell ac-program-table-shell"><div class="ac-table-scroll"><table class="ac-course-table ac-program-table" data-as-ui-ready="1"><caption class="sr-only">Majors</caption><thead><tr>
			<th scope="col"><?= $programSortHeading('major', 'id', 'Major ID') ?></th><th scope="col"><?= $programSortHeading('major', 'name', 'Program name') ?></th><th scope="col"><?= $programSortHeading('major', 'department', 'Department') ?></th><th scope="col"><?= $programSortHeading('major', 'requirements', 'Requirements') ?></th><th scope="col">Actions</th>
		</tr></thead><tbody>
		<?php if ($majors === []): ?><tr><td colspan="5" class="ac-program-no-results">No majors match these filters.</td></tr><?php endif; ?>
		<?php foreach ($majors as $major): ?>
			<tr><td><?= e((string) $major['program_ID']) ?></td><td class="ac-course-name"><?= e($major['program_Name']) ?></td><td><?= e($major['dept_Name']) ?></td><td><?= number_format((int) $major['requirement_Count']) ?></td>
			<td class="ac-program-row-actions"><a class="ac-edit" href="academic.php?tab=programs&amp;program_tab=requirements&amp;requirement_type=major&amp;selected_program_id=<?= e((string) $major['program_ID']) ?>">View</a>
			<?php if ($isFullAccess): ?><a class="ac-edit" href="academic.php?tab=programs&amp;program_tab=create&amp;edit_program_type=major&amp;edit_program_id=<?= e((string) $major['program_ID']) ?>">Edit</a><form method="post" action="academic.php?tab=programs" class="ac-inline-form" data-delete-program data-program-name="<?= e($major['program_Name']) ?>" data-program-id="<?= e((string) $major['program_ID']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_program"><input type="hidden" name="program_tab" value="majors"><input type="hidden" name="program_type" value="major"><input type="hidden" name="program_id" value="<?= e((string) $major['program_ID']) ?>"><button class="ac-delete-button ac-delete-compact" type="submit">Delete</button></form><?php endif; ?>
			</td></tr>
		<?php endforeach; ?>
		</tbody></table></div></div>
		<div class="ac-program-table-footer"><span>Showing <?= $majorList['total'] === 0 ? '0' : (($majorList['page'] - 1) * $majorList['per_page'] + 1) . '–' . min($majorList['page'] * $majorList['per_page'], $majorList['total']) ?> of <?= number_format($majorList['total']) ?> records</span><?= $programPagination('major', $majorList) ?></div>
	</section>
	<section class="ac-program-pane" id="ac-program-panel-minors" role="tabpanel" aria-labelledby="ac-program-tab-minors" data-program-panel="minors" <?= $programTab !== 'minors' ? 'hidden' : '' ?>>
		<div class="ac-program-pane-heading"><h3>Minors <span>(<?= number_format($minorList['total']) ?>)</span></h3>
			<?php if ($isFullAccess): ?><button type="button" class="ac-primary" data-program-create="minor">＋ Add Minor</button><?php endif; ?>
		</div>
		<form method="get" action="academic.php" class="ac-program-filters" role="search" aria-label="Search minors">
			<input type="hidden" name="tab" value="programs"><input type="hidden" name="program_tab" value="minors">
			<label class="sr-only" for="ac-minor-search">Search minor ID, name, or department</label><input type="search" id="ac-minor-search" name="minor_q" value="<?= e($minorSearch) ?>" placeholder="Search minors by ID, name, or department">
			<label class="sr-only" for="ac-minor-department">Filter minors by department</label><select id="ac-minor-department" name="minor_department"><option value="0">All departments</option><?php foreach ($departments as $department): ?><option value="<?= e((string) $department['dept_ID']) ?>" <?= $minorDepartment === (int) $department['dept_ID'] ? 'selected' : '' ?>><?= e($department['dept_Name']) ?></option><?php endforeach; ?></select>
			<button type="submit" class="ac-primary">Search</button><a class="ac-cancel-button" href="academic.php?tab=programs&program_tab=minors">Reset</a>
		</form>
		<div class="ac-table-shell ac-program-table-shell"><div class="ac-table-scroll"><table class="ac-course-table ac-program-table" data-as-ui-ready="1"><caption class="sr-only">Minors</caption><thead><tr>
			<th scope="col"><?= $programSortHeading('minor', 'id', 'Minor ID') ?></th><th scope="col"><?= $programSortHeading('minor', 'name', 'Program name') ?></th><th scope="col"><?= $programSortHeading('minor', 'department', 'Department') ?></th><th scope="col"><?= $programSortHeading('minor', 'requirements', 'Requirements') ?></th><th scope="col">Actions</th>
		</tr></thead><tbody>
		<?php if ($minors === []): ?><tr><td colspan="5" class="ac-program-no-results">No minors match these filters.</td></tr><?php endif; ?>
		<?php foreach ($minors as $minor): ?>
			<tr><td><?= e((string) $minor['program_ID']) ?></td><td class="ac-course-name"><?= e($minor['program_Name']) ?></td><td><?= e($minor['dept_Name']) ?></td><td><?= number_format((int) $minor['requirement_Count']) ?></td>
			<td class="ac-program-row-actions"><a class="ac-edit" href="academic.php?tab=programs&amp;program_tab=requirements&amp;requirement_type=minor&amp;selected_program_id=<?= e((string) $minor['program_ID']) ?>">View</a>
			<?php if ($isFullAccess): ?><a class="ac-edit" href="academic.php?tab=programs&amp;program_tab=create&amp;edit_program_type=minor&amp;edit_program_id=<?= e((string) $minor['program_ID']) ?>">Edit</a><form method="post" action="academic.php?tab=programs" class="ac-inline-form" data-delete-program data-program-name="<?= e($minor['program_Name']) ?>" data-program-id="<?= e((string) $minor['program_ID']) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_program"><input type="hidden" name="program_tab" value="minors"><input type="hidden" name="program_type" value="minor"><input type="hidden" name="program_id" value="<?= e((string) $minor['program_ID']) ?>"><button class="ac-delete-button ac-delete-compact" type="submit">Delete</button></form><?php endif; ?>
			</td></tr>
		<?php endforeach; ?>
		</tbody></table></div></div>
		<div class="ac-program-table-footer"><span>Showing <?= $minorList['total'] === 0 ? '0' : (($minorList['page'] - 1) * $minorList['per_page'] + 1) . '–' . min($minorList['page'] * $minorList['per_page'], $minorList['total']) ?> of <?= number_format($minorList['total']) ?> records</span><?= $programPagination('minor', $minorList) ?></div>
	</section>
	<?php require __DIR__ . '/academic_program_forms.php'; ?>
	<?php require __DIR__ . '/academic_program_requirements.php'; ?>
</section>
