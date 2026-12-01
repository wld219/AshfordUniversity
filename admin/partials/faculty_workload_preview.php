<?php
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);
?>
<section class="faculty-workload-preview" data-workload-preview-panel role="status" aria-live="polite" aria-atomic="true">
	<h3>Teaching workload preview</h3>
	<p class="faculty-workload-state" data-workload-state>Select an instructor, course, and semester to preview workload.</p>
	<dl class="faculty-workload-values" data-workload-values hidden>
		<div><dt>Faculty member</dt><dd data-workload-faculty>—</dd></div>
		<div><dt>Stored employment type</dt><dd data-workload-stored-type>—</dd></div>
		<div><dt>Selected semester</dt><dd data-workload-semester>—</dd></div>
		<div><dt>Active sections before assignment</dt><dd data-workload-sections>—</dd></div>
		<div><dt>Current teaching credits</dt><dd data-workload-current-credits>—</dd></div>
		<div><dt>Proposed total credits</dt><dd data-workload-proposed-credits>—</dd></div>
		<div><dt>Calculated workload classification</dt><dd data-workload-classification>—</dd></div>
	</dl>
	<p class="faculty-workload-notice" data-workload-notice hidden></p>
</section>
