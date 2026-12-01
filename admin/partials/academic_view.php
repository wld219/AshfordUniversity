<?php
declare(strict_types=1);
require_once __DIR__ . '/../internal_access_guard.php';
admin_block_direct_include(__FILE__);

$activeTab = (string)($_GET['tab'] ?? 'courses');
if (!in_array($activeTab,['courses','departments','programs','prerequisites'],true)) $activeTab='courses';
if ($editCourse !== null) $activeTab='courses';
?>
<style>
.academic-page{--ac-navy:#102b55;--ac-blue:#0863b5;--ac-ink:#172f54;--ac-muted:#536783;--ac-line:#d7e1ed;--ac-soft:#edf4fb;color:var(--ac-ink)}
.content>h1{display:none}
.academic-page *{box-sizing:border-box}
.ac-heading{padding:0 0 16px;border-bottom:1px solid var(--ac-line);margin:0 0 18px}
.ac-heading-row{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.ac-heading h1{font-size:clamp(25px,3vw,34px);line-height:1.15;margin:0;color:var(--ac-navy);letter-spacing:-.035em}
.ac-heading p{margin:7px 0 0;color:var(--ac-muted);font-size:15px}
.ac-access{display:inline-flex;align-items:center;gap:6px;background:#138342;color:#fff;font-size:12px;font-weight:700;padding:6px 11px;border-radius:999px}
.ac-access.readonly{background:#526882}
.ac-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:0 0 22px}
.ac-stat{display:flex;align-items:center;gap:14px;min-height:94px;padding:16px 18px;background:#fff;border:1px solid #dce5ef;border-radius:13px;box-shadow:0 2px 8px rgba(19,48,86,.045)}
.ac-stat-icon{width:52px;height:52px;display:grid;place-items:center;flex:0 0 52px;border-radius:12px;background:#e9f2fb;color:#14518d}
.ac-stat-icon svg{width:27px;height:27px}
.ac-stat-label{font-size:14px;font-weight:600;color:#334d70}
.ac-stat-value{font-size:29px;line-height:1.1;font-weight:750;color:var(--ac-navy);font-variant-numeric:tabular-nums;margin-top:3px}
.ac-tabs{display:flex;gap:8px;flex-wrap:wrap;padding-bottom:16px;margin:0 0 20px;border-bottom:1px solid var(--ac-line)}
.ac-tabs button{min-height:43px;padding:9px 17px;border:1px solid #d1dce9;border-radius:9px;background:#fff;color:#192c49;font-size:14px;font-weight:600;font-family:inherit;cursor:pointer}
.ac-tabs button.active{background:var(--ac-navy);border-color:var(--ac-navy);color:#fff}
.ac-tabs button:focus-visible,.ac-primary:focus-visible,.ac-secondary:focus-visible,.academic-page input:focus-visible,.academic-page select:focus-visible{outline:3px solid #77b6f1;outline-offset:2px}
.ac-panel[hidden]{display:none!important}
.ac-section-head{display:flex;justify-content:space-between;align-items:center;gap:14px;margin:0 0 14px}
.ac-section-head h2{font-size:21px;line-height:1.25;margin:0;color:var(--ac-navy)}
.ac-section-head p{margin:4px 0 0;color:var(--ac-muted);font-size:14px}
.ac-primary{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:8px 14px;border:1px solid #075ba8;border-radius:9px;background:#0863b5;color:white;font-size:14px;font-weight:650;text-decoration:none;cursor:pointer;white-space:nowrap}
.ac-primary:hover{background:#064f91}
.ac-add-panel{margin:0 0 16px;padding:16px;border:1px solid var(--ac-line);border-radius:11px;background:#fff}
.ac-add-panel[hidden]{display:none!important}
.ac-add-panel>section.card{padding:0;margin:0;border:0;box-shadow:none}
.ac-add-panel>section.card h2{font-size:17px;color:var(--ac-navy)}
.ac-create-title{display:flex;align-items:center;justify-content:space-between;margin:-16px -16px 14px;padding:10px 16px;background:#e6f0fd;border-bottom:1px solid #d6e4f5}
.ac-create-title h2{font-size:17px!important;margin:0;color:var(--ac-navy)}
.ac-create-close{width:34px;height:34px;border:0;border-radius:7px;background:transparent;color:var(--ac-navy);font-size:25px;line-height:1;cursor:pointer}
.ac-create-form{margin:0!important}
.ac-create-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 20px}
.ac-field{min-width:0;display:flex;flex-direction:column;gap:5px}
.ac-field label{font-size:13px;font-weight:650;color:#1c3559}
.ac-field label span{color:#b42318}
.ac-field input,.ac-field select,.ac-field textarea{width:100%;min-height:40px;padding:8px 12px;border:1px solid #bccde0;border-radius:7px;background:#fff;color:#173255;font-size:14px;font-weight:400;font-family:inherit}
.ac-field input:disabled{background:#f1f4f8;color:#7d8ba0;cursor:not-allowed}
.ac-id-control{display:flex;min-width:0;gap:8px}
.ac-id-control>span{display:grid;place-items:center;min-width:72px;padding:0 10px;border:1px solid #d3dfec;border-radius:7px;background:#edf2f7;color:#294363;font-weight:650}
.ac-id-control input{flex:1;min-width:0}
.ac-id-control.is-available input{border-color:#219653;box-shadow:0 0 0 1px #219653 inset}
.ac-id-control.is-error input{border-color:#d92d20;box-shadow:0 0 0 1px #d92d20 inset}
#edit-course-id-control.is-error input,#edit-course-id-control.is-error input:focus,#edit-course-id-control.is-error input:focus-visible{border:1px solid #d92d20!important;box-shadow:0 0 0 1px #d92d20 inset;outline:2px solid #d92d20!important;outline-offset:1px}
#edit-course-id-control.is-available input,#edit-course-id-control.is-available input:focus,#edit-course-id-control.is-available input:focus-visible{border:1px solid #219653!important;box-shadow:0 0 0 1px #219653 inset}
.ac-id-control.is-locked input{background:#f1f4f8;color:#66758a;cursor:not-allowed}
.ac-course-id-status{min-height:18px;font-size:12px;color:#5b6f89}
.ac-course-id-status.available{color:#16803b}.ac-course-id-status.error{color:#b42318}
.ac-suggestions{display:flex;flex-wrap:wrap;gap:5px;margin-top:4px}
.ac-suggestions button{border:1px solid #efb8b5;border-radius:5px;background:#fff;color:#9d241c;padding:3px 7px;font-size:11px;cursor:pointer}
.ac-credits-field{max-width:330px}
.ac-description-field{grid-column:1/-1}
.ac-field textarea{min-height:76px;resize:vertical}
.ac-description-count{text-align:right;color:#667a92;font-size:12px}
.ac-name-feedback{min-height:18px;font-size:12px;color:#5b6f89}
.ac-name-feedback.error{color:#b42318}.ac-name-feedback.warning{color:#8a5700}.ac-name-feedback.valid{color:#16803b}
.ac-name-review{margin-top:6px;padding:9px 10px;border:1px solid #e6c16c;border-radius:7px;background:#fff8e7;color:#654b12;font-size:12px}
.ac-name-review ul{margin:0 0 6px;padding-left:18px}.ac-name-review label{display:flex;align-items:flex-start;gap:7px;font-weight:550}.ac-name-review input{width:auto;min-height:auto;margin-top:2px}
.ac-lock-note{margin:11px 0 0;color:#536783;font-size:12px}
.ac-create-actions{display:flex;justify-content:flex-end;align-items:center;gap:10px;margin-top:12px}
.ac-cancel-button{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:8px 14px;border:1px solid #d1dce9;border-radius:8px;background:#fff;color:#213b60;font-weight:600;text-decoration:none;cursor:pointer}
.ac-edit-actions{justify-content:space-between}
.ac-edit-actions-right{display:flex;align-items:center;gap:10px}
.ac-delete-button{display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:8px 14px;border:1px solid #b42318;border-radius:8px;background:#fff1f0;color:#b42318;font-family:inherit;font-size:14px;font-weight:650;cursor:pointer}
.ac-delete-button:hover{background:#fee4e2}
.ac-create-actions .ac-primary:disabled{opacity:.52;cursor:not-allowed}
.ac-filters{display:grid;grid-template-columns:minmax(260px,1.6fr) minmax(180px,1fr) minmax(160px,.9fr);gap:12px;margin:0 0 14px}
.ac-filters input,.ac-filters select{width:100%;height:44px;padding:0 13px;border:1px solid #bfcfe0;border-radius:8px;background:#fff;color:#172f54;font-size:14px;font-weight:400;font-family:inherit}
.ac-table-shell{border:1px solid #dbe4ef;border-radius:12px;background:#fff;overflow:hidden;box-shadow:0 2px 7px rgba(19,48,86,.035)}
.ac-table-scroll{width:100%;overflow-x:auto}
.ac-course-table{width:100%;min-width:620px;border-collapse:collapse;font-size:14px}
.ac-course-table th{padding:12px 16px;text-align:left;background:#eaf0f7;color:#17365e;font-size:13px;font-weight:700;border-bottom:1px solid #d6e0eb;white-space:nowrap}
.ac-sort-button{display:inline-flex;align-items:center;gap:6px;padding:0;border:0;background:transparent;color:inherit;font:inherit;text-align:inherit;cursor:pointer}
.ac-sort-button:hover{text-decoration:underline;text-underline-offset:3px}
.ac-sort-button:focus-visible{outline:3px solid #77b6f1;outline-offset:3px;border-radius:3px}
.ac-sort-indicator{color:#7288a5;font-size:.9em}
.ac-course-table td{height:48px;padding:10px 16px;border-bottom:1px solid #e3eaf2;color:#1b3559}
.ac-course-table tbody tr:nth-child(even){background:#f7f9fc}
.ac-course-table tbody tr:last-child td{border-bottom:0}
.ac-course-table th:first-child,.ac-course-table td:first-child{padding-left:20px}
.ac-course-table .ac-course-name{font-weight:550}
.ac-edit{display:inline-flex;align-items:center;justify-content:center;min-height:31px;padding:5px 11px;border:1px solid #b9d4ee;border-radius:6px;background:#eaf4fe;color:#07569b;font-size:12px;font-weight:650;text-decoration:none}
.ac-edit:hover{background:#d9ebfc}
.ac-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:14px 0 0;color:#4e6381;font-size:14px}
.ac-pages{display:flex;align-items:center;gap:5px}
.ac-pages button{height:36px;min-width:36px;padding:0 10px;border:1px solid #d2deea;border-radius:7px;background:#fff;color:#18365f;font-size:13px;cursor:pointer}
.ac-pages button.current{background:#075da8;border-color:#075da8;color:#fff}
.ac-pages button:disabled{opacity:.48;cursor:default}
.ac-empty{padding:26px 16px!important;text-align:center;color:#62758f!important}
.ac-panel .card{margin-bottom:14px;padding:16px}
.ac-panel .table-wrap{max-width:100%;overflow-x:auto}
.ac-panel table{width:100%;font-size:13px}
.ac-panel th,.ac-panel td{padding:9px 10px;vertical-align:middle}
.ac-panel th{position:sticky;top:0;background:#eaf0f7;color:#17365e;z-index:1}
.ac-panel td details summary,.ac-subsection>summary{cursor:pointer}
.ac-subsection{margin:0 0 14px;border:1px solid var(--ac-line);border-radius:10px;padding:12px;background:#fff}
.ac-subsection>summary{font-weight:650;padding:5px}
.ac-subsection>.card,.ac-subsection>.grid2{margin-top:12px}
.ac-form{margin:12px 0}.ac-form summary{cursor:pointer;font-weight:600;padding:12px}.ac-form .card{box-shadow:none}
.ac-hide-contact table th:nth-child(4),.ac-hide-contact table td:nth-child(4),.ac-hide-contact table th:nth-child(5),.ac-hide-contact table td:nth-child(5){display:none}
.ac-secondary{font-size:13px;border:1px solid #d0dce9;border-radius:7px;background:#fff;padding:8px 12px;cursor:pointer}
.ac-tools{display:flex;gap:12px;align-items:center;justify-content:space-between;margin:12px 0;flex-wrap:wrap}
.ac-tools input{padding:9px;border:1px solid #d0dce9;border-radius:7px;max-width:100%;width:310px}
.ac-panel table tr[hidden]{display:none!important}
.ac-prereq-heading{margin-bottom:14px}
.ac-prereq-layout{display:grid;grid-template-columns:minmax(280px,.78fr) minmax(0,1.82fr);gap:18px;align-items:stretch}
.ac-prereq-card{min-width:0;background:#fff;border:1px solid #d7e1ed;border-radius:14px;padding:18px;box-shadow:0 2px 7px rgba(19,48,86,.04)}
.ac-prereq-card h3{margin:0;color:var(--ac-navy);font-size:19px;letter-spacing:-.02em}
.ac-prereq-select-card>form{display:grid;gap:6px;margin-top:7px}
.ac-prereq-card select,.ac-prereq-card input[type=search],.ac-prereq-add-panel input[type=search],.ac-prereq-add-panel select{height:42px;width:100%;border:1px solid #bdcde0;border-radius:8px;padding:0 12px;background:#fff;color:#172f54;font:inherit}
.ac-prereq-search-label{font-size:12px;font-weight:650;color:#294465}
.ac-prereq-facts{display:grid;gap:0;margin:14px 0 16px;padding:10px 14px;border-radius:11px;background:#f0f5fb}
.ac-prereq-facts>div{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:6px 0}
.ac-prereq-facts dt{color:#405b7d}.ac-prereq-facts dd{margin:0;color:#122d55;font-weight:700;text-align:right}.ac-prereq-logic-hint{color:#536783;cursor:help}
.ac-prereq-side-actions{display:grid;gap:9px}.ac-prereq-side-actions>.ac-primary,.ac-prereq-outline{width:100%;min-height:43px}
.ac-prereq-outline{border:1px solid #0863b5;border-radius:9px;background:#fff;color:#0759a6;font:inherit;font-weight:650;cursor:pointer}.ac-prereq-outline:hover{background:#f2f7fd}
.ac-prereq-list-head{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:14px}.ac-prereq-table-search{display:block;width:min(100%,310px);flex:0 1 310px}.ac-prereq-table-search input{height:40px!important}
.ac-prereq-table-scroll{max-width:100%;overflow-x:auto;border:1px solid #dbe4ef;border-radius:11px}.ac-prereq-table{width:100%;min-width:650px;border-collapse:collapse;font-size:14px}.ac-prereq-table th{padding:11px 14px;text-align:left;background:#eaf0f7;color:#17365e;font-size:12px;font-weight:700;border-bottom:1px solid #d5e0ec;white-space:nowrap}.ac-prereq-table td{height:53px;padding:10px 14px;border-bottom:1px solid #e3eaf2;color:#1b3559}.ac-prereq-table tbody tr:nth-child(even){background:#f7f9fc}.ac-prereq-table tbody tr:last-child td{border-bottom:0}.ac-prereq-table th button{border:0;background:none;padding:0;color:inherit;font:inherit;cursor:pointer}.ac-prereq-table th button:focus-visible{outline:3px solid #77b6f1;outline-offset:3px}.ac-prereq-table th[aria-sort=ascending] button:after{content:' ↑'}.ac-prereq-table th[aria-sort=descending] button:after{content:' ↓'}
.ac-prereq-remove{min-height:34px;padding:6px 11px;border:1px solid #075ba8;border-radius:7px;background:#0863b5;color:#fff;font:inherit;font-size:13px;font-weight:650;cursor:pointer}.ac-prereq-remove:hover{background:#064f91}
.ac-prereq-bulk-toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin:0 0 10px;color:#4e6381;font-size:13px}.ac-prereq-bulk-toolbar>div{display:flex;gap:8px}.ac-prereq-bulk-toolbar button:disabled{opacity:.48;cursor:not-allowed}.ac-prereq-select-cell{width:42px;text-align:center!important}.ac-prereq-table input[type=checkbox]{appearance:auto;box-sizing:border-box;width:17px!important;height:17px;min-height:17px!important;margin:0;padding:0!important;accent-color:#075da8;vertical-align:middle}
.ac-prereq-pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:14px;color:#4e6381;font-size:13px}.ac-prereq-pages{display:flex;gap:5px}.ac-prereq-pages button{min-width:34px;height:34px;border:1px solid #d2deea;border-radius:7px;background:#fff;color:#17365e;cursor:pointer}.ac-prereq-pages button.current{background:var(--ac-navy);color:#fff;border-color:var(--ac-navy)}.ac-prereq-pages button:disabled{opacity:.45;cursor:default}
.ac-prereq-review-queue{display:grid;gap:9px;margin:10px 0 14px;padding:12px;border:1px solid #e1e8f0;border-radius:9px;background:#f8faff}.ac-prereq-review-queue h4{margin:0;color:var(--ac-navy)}.ac-prereq-review-row{display:grid;grid-template-columns:minmax(200px,1fr) minmax(270px,1.2fr);gap:10px;align-items:center;padding:9px;background:#fff;border:1px solid #e0e8f2;border-radius:8px}.ac-prereq-review-actions{display:grid;grid-template-columns:1fr 1fr;gap:7px}.ac-prereq-review-actions form{display:grid;gap:5px}.ac-prereq-review-actions input{box-sizing:border-box;width:100%;min-width:0;height:34px;padding:5px 8px;border:1px solid #b9c9dd;border-radius:6px}.ac-prereq-review-actions button{min-height:32px}@media(max-width:760px){.ac-prereq-review-row{grid-template-columns:1fr}.ac-prereq-review-actions{grid-template-columns:1fr}}.ac-prereq-empty{padding:18px 12px;color:#536783;text-align:center}.ac-prereq-add-panel{margin-top:16px;border:1px solid #d7e1ed;border-radius:12px;background:#fff;padding:16px}.ac-prereq-add-panel[hidden],.ac-prereq-add-panel [hidden]{display:none!important}.ac-prereq-add-title{display:flex;align-items:center;justify-content:space-between;margin:-16px -16px 14px;padding:10px 16px;background:#e6f0fd;border-bottom:1px solid #d6e4f5}.ac-prereq-add-title h3{margin:0;color:var(--ac-navy);font-size:17px}.ac-prereq-add-title button{height:34px;width:34px;border:0;background:transparent;color:var(--ac-navy);font-size:25px;cursor:pointer}.ac-prereq-form-grid{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(190px,.7fr);gap:18px}.ac-prereq-option-tools>label:not(.ac-prereq-show-ineligible),.ac-prereq-grade-field>label{display:block;margin-bottom:6px;color:#1c3559;font-size:13px;font-weight:650}.ac-prereq-eligibility-heading{display:flex;align-items:baseline;justify-content:space-between;gap:10px;margin-top:12px;color:#1c3559}.ac-prereq-eligibility-heading h4,.ac-prereq-ineligible-group h4{margin:0;font-size:13px;font-weight:750}.ac-prereq-eligibility-heading>span{color:#536783;font-size:12px}.ac-prereq-option-list{max-height:300px;overflow-y:auto;overscroll-behavior:contain;margin-top:7px;border:1px solid #dbe4ef;border-radius:8px}.ac-prereq-add-panel .ac-prereq-option{box-sizing:border-box;display:flex;align-items:center;gap:10px;min-height:46px;margin:0;padding:5px 11px;border-bottom:1px solid #e7edf4;cursor:pointer;white-space:nowrap}.ac-prereq-option:last-child{border-bottom:0}.ac-prereq-option:nth-child(even){background:#f7f9fc}.ac-prereq-add-panel .ac-prereq-option input[type=checkbox]{appearance:auto;box-sizing:border-box;display:block;flex:0 0 18px;width:18px!important;height:18px;min-height:18px!important;margin:0;padding:0!important;border:1px solid #8da4bf;border-radius:4px;background:#fff;accent-color:#075da8;cursor:pointer}.ac-prereq-option span{display:block;flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ac-prereq-option span small{display:block;margin-top:2px;color:#60748e;font-size:11px;line-height:1.25;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.ac-prereq-option span .ac-prereq-ineligible-reason{color:#9a352f;white-space:normal}.ac-prereq-add-panel .ac-prereq-option.is-ineligible{align-items:flex-start;min-height:58px;cursor:default;background:#fbfcfe}.ac-prereq-add-panel .ac-prereq-option.is-ineligible input[type=checkbox]{cursor:not-allowed;margin-top:3px}.ac-prereq-ineligible-group{margin-top:12px}.ac-prereq-show-ineligible{display:flex!important;align-items:center;gap:8px;margin:10px 0 0!important;font-size:12px!important;font-weight:600!important;color:#405b7d!important;cursor:pointer}.ac-prereq-add-panel .ac-prereq-show-ineligible input[type=checkbox]{appearance:auto;flex:0 0 16px;width:16px!important;height:16px;min-height:16px!important;margin:0;padding:0!important;accent-color:#075da8}.ac-prereq-grade-field p{margin:8px 0;color:#536783;font-size:13px}.ac-prereq-selected-count{margin:7px 2px 0;color:#536783;font-size:12px}.ac-prereq-form-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:14px;padding-top:13px;border-top:1px solid #e1e8f0}.ac-prereq-add-panel button:focus-visible,.ac-prereq-card input:focus-visible,.ac-prereq-card select:focus-visible,.ac-prereq-add-panel input:focus-visible,.ac-prereq-add-panel select:focus-visible{outline:3px solid #77b6f1;outline-offset:2px}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
@media(max-width:900px){.ac-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.ac-filters{grid-template-columns:1fr 1fr}.ac-filters input{grid-column:1/-1}}
@media(max-width:1050px){.ac-prereq-layout{grid-template-columns:1fr}.ac-prereq-select-card{max-width:none}}
@media(max-width:650px){.ac-prereq-card{padding:14px}.ac-prereq-list-head{align-items:stretch;flex-direction:column}.ac-prereq-table-search{width:100%;flex-basis:auto}.ac-prereq-form-grid{grid-template-columns:1fr}.ac-prereq-pagination{align-items:flex-start;flex-direction:column}.ac-prereq-pages{max-width:100%;overflow-x:auto}.ac-prereq-side-actions button{min-height:46px}.ac-prereq-form-actions{flex-direction:column-reverse}.ac-prereq-form-actions button{width:100%;min-height:44px}}
@media(max-width:560px){.ac-stats{gap:9px}.ac-stat{min-height:79px;padding:12px;gap:10px}.ac-stat-icon{width:42px;height:42px;flex-basis:42px}.ac-stat-icon svg{width:23px;height:23px}.ac-stat-label{font-size:12px}.ac-stat-value{font-size:24px}.ac-tabs{display:grid;grid-template-columns:1fr 1fr}.ac-tabs button{padding:8px 6px;font-size:13px}.ac-section-head{align-items:flex-start}.ac-section-head h2{font-size:19px}.ac-filters{grid-template-columns:1fr}.ac-filters input{grid-column:auto}.ac-filters input,.ac-filters select{height:46px;font-size:16px}.ac-pagination{align-items:flex-start;flex-direction:column}.ac-pages{width:100%;overflow-x:auto;padding-bottom:3px}.ac-heading p{font-size:14px}}
@media(max-width:650px){.ac-create-grid{grid-template-columns:1fr}.ac-description-field{grid-column:auto}.ac-credits-field{max-width:none}.ac-create-actions{justify-content:stretch}.ac-create-actions button{flex:1;min-height:44px}.ac-field input,.ac-field select,.ac-field textarea{font-size:16px}}
.ac-program-workspace{padding:16px;background:#fff;border:1px solid var(--ac-line);border-radius:14px;box-shadow:0 2px 8px rgba(19,48,86,.04)}
.ac-program-workspace-title{display:flex;align-items:center;gap:9px;min-height:48px;margin:0 0 14px;padding:8px 14px;border:1px solid #d6a300;border-radius:10px;color:var(--ac-navy)}
.ac-program-workspace-title h3{margin:0;font-size:17px;font-weight:750}
.ac-program-caret{font-size:16px}
.ac-program-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 2px;padding:0 8px;border-bottom:1px solid var(--ac-line)}
.ac-program-tabs button{min-height:42px;padding:8px 14px;border:1px solid #d2deeb;border-bottom-color:#d2deeb;border-radius:9px 9px 0 0;background:#fff;color:var(--ac-navy);font-size:14px;font-weight:650;font-family:inherit;cursor:pointer}
.ac-program-tabs button.active{background:var(--ac-navy);border-color:var(--ac-navy);color:#fff}
.ac-program-tabs button:focus-visible,.ac-program-workspace input:focus-visible,.ac-program-workspace select:focus-visible,.ac-program-workspace button:focus-visible{outline:3px solid #77b6f1;outline-offset:2px}
.ac-program-pane[hidden]{display:none!important}
.ac-program-pane{padding:14px 8px 4px}
.ac-program-pane-head,.ac-program-pane-heading,.ac-program-requirements-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:0 0 12px}
.ac-program-pane-head h3,.ac-program-pane-heading h3,.ac-program-requirements-head h4{margin:0;color:var(--ac-navy);font-size:20px;line-height:1.25}
.ac-program-pane-head h4{margin:0;color:var(--ac-navy);font-size:16px}
.ac-program-pane-head p{margin:3px 0 0;color:var(--ac-muted);font-size:13px}
.ac-program-pane-heading h3 span{font-weight:600}
.ac-program-filters{display:grid;grid-template-columns:minmax(260px,1.5fr) minmax(180px,1fr) auto auto;align-items:end;gap:10px;margin:0 0 12px}
.ac-program-filters input,.ac-program-filters select,.ac-program-selection input,.ac-program-selection select,.ac-program-workspace .ac-field input,.ac-program-workspace .ac-field select{width:100%;height:42px;padding:0 11px;border:1px solid #bdcde0;border-radius:8px;background:#fff;color:#173255;font-size:14px;font-weight:400;font-family:inherit}
.ac-program-filters .ac-primary,.ac-program-filters .ac-cancel-button{min-height:42px}
.ac-program-table-shell{box-shadow:none}
.ac-program-table{min-width:780px}
.ac-program-table th,.ac-program-table td{padding:9px 12px}
.ac-program-table td{height:45px}
.ac-program-row-actions{display:flex;align-items:center;gap:5px;white-space:nowrap}
.ac-inline-form,.ac-program-row-actions form{display:inline-flex;margin:0}
.ac-delete-compact{min-height:31px;padding:5px 9px;font-size:12px}
.ac-program-no-results{height:68px;text-align:center;color:var(--ac-muted)}
.ac-program-table-footer{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:12px;color:var(--ac-muted);font-size:13px}
.ac-program-pagination{margin:0;justify-content:flex-end;gap:8px}
.ac-program-pagination .ac-pages{display:flex;align-items:center;gap:5px}
.ac-program-pagination .ac-page-link{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:34px;padding:0 8px;border:1px solid #d1dce9;border-radius:7px;background:#fff;color:#17365e;text-decoration:none;font-weight:650}
.ac-program-pagination .ac-page-link.active{background:#075da8;border-color:#075da8;color:#fff}
.ac-program-pagination .ac-page-link[aria-disabled="true"]{opacity:.45;pointer-events:none}
.ac-program-pagination .ac-page-ellipsis{padding:0 2px}
.ac-program-form{margin:0}
.ac-program-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px 18px;max-width:900px}
.ac-program-id-row{display:flex;align-items:center;gap:8px}
.ac-program-id-row input{flex:1;min-width:0}
.ac-program-id-row input[readonly]{background:#f2f6fa;color:#294363}
.ac-program-manual{display:flex;align-items:center;gap:7px;margin-top:7px;color:#405b7d;font-size:12px;font-weight:600}
.ac-program-manual input,.ac-program-course-option input,.ac-program-checkbox-col input{appearance:auto!important;width:17px!important;height:17px!important;min-height:17px!important;margin:0;padding:0!important;accent-color:#075da8}
.ac-program-feedback{min-height:17px;color:var(--ac-muted);font-size:12px}
.ac-program-feedback.is-available{color:#16803b}.ac-program-feedback.is-error{color:#b42318}.ac-program-feedback.is-checking{color:#536783}
.ac-program-suggestions{display:flex;flex-wrap:wrap;align-items:center;gap:5px;margin-top:3px}
.ac-program-suggestions[hidden]{display:none!important}
.ac-program-suggestions button{border:1px solid #b8d1e9;border-radius:6px;background:#f5f9fe;color:#12528f;padding:4px 8px;font-size:12px;font-weight:600;font-family:inherit;cursor:pointer}
.ac-program-form-actions{display:flex;justify-content:flex-end;gap:9px;margin-top:16px;padding-top:13px;border-top:1px solid var(--ac-line)}
.ac-program-form-actions button:disabled{opacity:.48;cursor:not-allowed}
.ac-program-readonly,.ac-program-empty{padding:16px;border:1px solid #dce5ef;border-radius:9px;background:#f8fafc;color:#526783}
.ac-program-selection{display:grid;grid-template-columns:minmax(160px,.55fr) minmax(220px,1fr) minmax(260px,1.2fr);gap:12px;margin:0 0 14px}
.ac-program-selection .ac-field{min-width:0}
.ac-program-detail-strip{display:flex;flex-wrap:wrap;gap:20px;margin:0 0 14px;padding:11px 14px;border:1px solid #dbe5f0;border-radius:9px;background:#f2f6fb}
.ac-program-detail-strip div{display:flex;align-items:baseline;gap:8px}.ac-program-detail-strip span{color:#536783;font-size:12px}.ac-program-detail-strip strong{color:var(--ac-navy);font-size:14px}
.ac-requirement-add{margin:0 0 18px;padding:13px;border:1px solid #dbe5f0;border-radius:10px;background:#fbfdff}
.ac-requirement-add-head{margin-bottom:10px}
.ac-requirement-add-head span{color:var(--ac-muted);font-size:12px}
.ac-program-add-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(180px,.6fr);gap:14px}
.ac-program-course-select input[type=search]{margin-bottom:8px}
.ac-program-course-list{max-height:260px;overflow:auto;border:1px solid #dbe4ef;border-radius:8px;background:#fff}
.ac-program-course-option{display:flex;align-items:center;gap:10px;min-height:43px;padding:6px 10px;border-bottom:1px solid #e7edf4;cursor:pointer;white-space:nowrap}
.ac-program-course-option:nth-child(even){background:#f7f9fc}.ac-program-course-option:last-child{border-bottom:0}
.ac-program-course-option>span{display:flex;align-items:baseline;gap:9px;min-width:0;flex:1;overflow:hidden;text-overflow:ellipsis}
.ac-program-course-option>span>span{overflow:hidden;text-overflow:ellipsis}.ac-program-course-option small{color:#637895;font-size:11px}
.ac-program-course-option[hidden]{display:none!important}
.ac-program-selected-count{margin-top:6px;color:var(--ac-muted);font-size:12px}
.ac-program-grade-control{align-self:start}
.ac-program-grade-control p{margin:7px 0 14px;color:var(--ac-muted);font-size:12px}
.ac-program-grade-control .ac-primary{width:100%}
.ac-program-requirements-head{margin:0 0 10px}
.ac-program-requirements-head h4{font-size:17px}
.ac-program-bulk-tools{display:flex;align-items:center;gap:7px;color:var(--ac-muted);font-size:12px}
.ac-program-bulk-tools button:disabled{opacity:.45;cursor:not-allowed}
.ac-program-checkbox-col{width:38px;text-align:center!important}
.ac-program-row-actions form{align-items:center}
.ac-program-row-actions .ac-edit{min-height:31px}
.ac-program-empty{display:grid;gap:3px;text-align:center}.ac-program-empty strong{color:var(--ac-navy)}
@media(max-width:850px){.ac-program-filters{grid-template-columns:1fr 1fr}.ac-program-filters input{grid-column:1/-1}.ac-program-selection{grid-template-columns:1fr 1fr}.ac-program-choice-select{grid-column:1/-1}}
@media(max-width:620px){.ac-program-workspace{padding:12px}.ac-program-tabs{display:grid;grid-template-columns:1fr 1fr;padding:0;gap:6px;border-bottom:0}.ac-program-tabs button{border-radius:8px;padding:8px 5px;font-size:12px}.ac-program-pane{padding:12px 0 2px}.ac-program-pane-heading{align-items:flex-start}.ac-program-filters,.ac-program-form-grid,.ac-program-selection,.ac-program-add-grid{grid-template-columns:1fr}.ac-program-filters input,.ac-program-filters select,.ac-program-selection input,.ac-program-selection select,.ac-program-workspace .ac-field input,.ac-program-workspace .ac-field select{height:46px;font-size:16px}.ac-program-choice-select{grid-column:auto}.ac-program-form-actions{flex-direction:column-reverse}.ac-program-form-actions>*{width:100%;min-height:44px}.ac-program-bulk-tools{flex-wrap:wrap;justify-content:flex-end}.ac-program-table-footer{align-items:flex-start;flex-direction:column}.ac-program-pagination{width:100%;justify-content:space-between}.ac-program-detail-strip{display:grid;grid-template-columns:1fr;gap:7px}.ac-program-row-actions{flex-wrap:wrap}.ac-program-course-option>span{gap:5px}.ac-program-course-option small{display:none}}
</style>
<main class="academic-page">
<header class="ac-heading">
  <div class="ac-heading-row"><h1>Academic Management</h1><span class="ac-access <?= $isFullAccess?'':'readonly' ?>"><?= e($securityLevel) ?></span></div>
  <p>Manage courses, departments, academic programs and prerequisites.</p>
</header>
<?php if ($error !== ''): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
<section class="ac-stats" aria-label="Academic catalog summary">
<?php
$summaryCards=[
 ['Departments',$academicCounts['departments'],'<path d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-7h6v7M8 10h.01M12 10h.01M16 10h.01"/>'],
 ['Majors',$academicCounts['majors'],'<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="M5 10.2V16c4.6 3.2 9.4 3.2 14 0v-5.8M21 8v7"/>'],
 ['Minors',$academicCounts['minors'],'<path d="m12 3 9 6-9 6-9-6 9-6Z"/><path d="m3 14 9 6 9-6"/>']
]; foreach($summaryCards as [$label,$count,$icon]): ?>
 <article class="ac-stat"><span class="ac-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?= $icon ?></svg></span><div><div class="ac-stat-label"><?= e($label) ?></div><div class="ac-stat-value"><?= number_format((int)$count) ?></div></div></article>
<?php endforeach; ?>
</section>
<nav class="ac-tabs" aria-label="Academic sections" role="tablist">
<?php foreach(['courses'=>'Courses','departments'=>'Departments','programs'=>'Majors & Minors','prerequisites'=>'Prerequisites'] as $key=>$label): ?>
<button type="button" role="tab" id="ac-tab-<?= e($key) ?>" aria-controls="ac-panel-<?= e($key) ?>" data-tab="<?= e($key) ?>"><?= e($label) ?></button>
<?php endforeach; ?>
</nav>
<?php
if ($isFullAccess) { ob_start();require __DIR__.'/academic_forms.php';$forms=ob_get_clean(); $formEnd=strpos($forms,'</section>'); }
ob_start();require __DIR__.'/academic_tables_courses.php';$courseTables=ob_get_clean(); $tableEnd=strpos($courseTables,'</section>');
?>
<section class="ac-panel" id="ac-panel-courses" role="tabpanel" aria-labelledby="ac-tab-courses" data-panel="courses">
<div class="ac-section-head"><div><h2>Course Catalog</h2><p>Search and manage courses across the full catalog.</p></div>
<?php if ($isFullAccess && $editCourse===null): ?><button type="button" class="ac-primary" id="ac-add-toggle" aria-expanded="<?= $error!==''?'true':'false' ?>" aria-controls="ac-add-form"><span aria-hidden="true">＋</span> Add Course</button><?php elseif ($isFullAccess): ?><a class="ac-secondary" href="academic.php?tab=courses">Back to Course Catalog</a><?php endif; ?>
</div>
<?php if ($isFullAccess): ?><div class="ac-add-panel" id="ac-add-form" <?= ($editCourse===null && $error==='')?'hidden':'' ?>><?= $formEnd!==false?substr($forms,0,$formEnd+10):$forms ?></div><?php endif; ?>
<div class="ac-filters" role="search" aria-label="Filter course catalog">
 <input type="search" id="ac-course-search" placeholder="Search courses…" aria-label="Search courses">
 <select id="ac-course-department" aria-label="Department"><option value="">All Departments</option><?php foreach($departments as $department): ?><option value="<?= e($department['dept_Name']) ?>"><?= e($department['dept_Name']) ?></option><?php endforeach; ?></select>
 <select id="ac-course-level" aria-label="Academic level"><option value="">All Levels</option><option value="Undergraduate">Undergraduate</option><option value="Graduate">Graduate</option></select>
</div>
<div class="ac-table-shell"><div class="ac-table-scroll"><table class="ac-course-table" data-as-ui-ready="1" data-academic-sort-default="0"><thead><tr><th scope="col">Course ID</th><th scope="col">Course Name</th><th scope="col">Credits</th><th scope="col">Level</th><th scope="col">Actions</th></tr></thead><tbody id="ac-course-rows">
<?php foreach($courses as $course): ?><tr data-course-row data-department="<?= e($course['dept_Name']) ?>" data-level="<?= e($course['course_Type']) ?>">
<td><?= e($course['course_ID']) ?></td><td class="ac-course-name" title="<?= e($course['course_Name']) ?>"><?= e($course['course_Name']) ?></td><td><?= e($course['course_Credits']) ?></td><td><?= e($course['course_Type']) ?></td><td><?php if($isFullAccess): ?><a class="ac-edit" href="academic.php?edit_course=<?= e($course['course_ID']) ?>">Edit</a><?php else: ?><span aria-label="Read only">—</span><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<div class="ac-pagination"><span id="ac-record-count" aria-live="polite"></span><nav class="ac-pages" aria-label="Course catalog pages" id="ac-page-buttons"></nav></div>
</section>
<section class="ac-panel ac-hide-contact" id="ac-panel-departments" role="tabpanel" aria-labelledby="ac-tab-departments" data-panel="departments">
<div class="ac-section-head"><div><h2>Departments</h2><p>View department chairs and manage contact information.</p></div><button type="button" class="ac-secondary" id="ac-contacts">Show Contact Details</button></div><?php require __DIR__.'/academic_tables_departments.php'; ?>
</section>
<section class="ac-panel" id="ac-panel-programs" role="tabpanel" aria-labelledby="ac-tab-programs" data-panel="programs">
<div class="ac-section-head"><div><h2>Majors &amp; Minors</h2><p>Academic programs and degree requirements.</p></div></div>
<?php require __DIR__.'/academic_tables_programs.php'; ?>
</section>
<section class="ac-panel" id="ac-panel-prerequisites" role="tabpanel" aria-labelledby="ac-tab-prerequisites" data-panel="prerequisites">
<?php require __DIR__.'/academic_prerequisites.php'; ?>
</section>
</main>
<script>
(function(){
// This page owns its catalog and secondary-table filtering; skip the shared enhancer.
document.querySelectorAll('.academic-page table').forEach(table=>table.dataset.asUiReady='1');
const panels=[...document.querySelectorAll('.ac-panel')], tabs=[...document.querySelectorAll('[data-tab]')];
function select(name){panels.forEach(p=>p.hidden=p.dataset.panel!==name);tabs.forEach(t=>{const active=t.dataset.tab===name;t.classList.toggle('active',active);t.setAttribute('aria-selected',active?'true':'false');t.tabIndex=active?0:-1;});}
tabs.forEach((t,i)=>{t.addEventListener('click',()=>{select(t.dataset.tab);history.replaceState(null,'','?tab='+encodeURIComponent(t.dataset.tab));});t.addEventListener('keydown',e=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(e.key))return;e.preventDefault();const next=e.key==='Home'?0:e.key==='End'?tabs.length-1:(i+(e.key==='ArrowRight'?1:tabs.length-1))%tabs.length;tabs[next].focus();tabs[next].click();});});
const addToggle=document.getElementById('ac-add-toggle'),addForm=document.getElementById('ac-add-form');if(addToggle&&addForm){const closeAdd=()=>{addForm.hidden=true;addToggle.setAttribute('aria-expanded','false');const form=document.getElementById('ac-create-form');if(form){form.reset();document.getElementById('dept_id')?.dispatchEvent(new Event('change',{bubbles:true}));document.getElementById('course_dsc')?.dispatchEvent(new Event('input',{bubbles:true}));}};addToggle.addEventListener('click',()=>{const open=addForm.hidden;addForm.hidden=!open;addToggle.setAttribute('aria-expanded',String(open));if(open)addForm.querySelector('#dept_id')?.focus();});document.getElementById('ac-create-close')?.addEventListener('click',closeAdd);document.getElementById('ac-create-cancel')?.addEventListener('click',closeAdd);}
document.getElementById('ac-edit-close')?.addEventListener('click',()=>{window.location.href='academic.php?tab=courses';});
const prereqCoursePicker=document.getElementById('ac-prereq-course-picker'),prereqCourseSearch=document.getElementById('ac-course-picker-search');
if(prereqCoursePicker){prereqCoursePicker.addEventListener('change',()=>document.getElementById('ac-prereq-course-form').submit());prereqCourseSearch?.addEventListener('input',()=>{const q=prereqCourseSearch.value.trim().toLowerCase();[...prereqCoursePicker.options].forEach(option=>{option.hidden=!!q&&!option.textContent.toLowerCase().includes(q);});});}
const prereqPanel=document.getElementById('ac-panel-prerequisites');
if(prereqPanel){
 const rows=[...prereqPanel.querySelectorAll('[data-prereq-row]')],searchBox=document.getElementById('ac-prereq-search'),countLabel=document.getElementById('ac-prereq-record-count'),pager=document.getElementById('ac-prereq-pages'),empty=document.getElementById('ac-prereq-no-results'),showAll=document.getElementById('ac-prereq-show-all'),listHeading=document.getElementById('ac-prereq-list-heading'),selectedID=prereqCoursePicker?.value||'',size=10;let page=0,allMode=false,sortIndex=0,sortDirection=1;
 const table=prereqPanel.querySelector('#ac-prereq-table');
 const sortRows=list=>[...list].sort((a,b)=>{const column=sortIndex+<?= $isFullAccess ? '1' : '0' ?>,av=a.children[column]?.dataset.sortValue||a.children[column]?.textContent.trim()||'',bv=b.children[column]?.dataset.sortValue||b.children[column]?.textContent.trim()||'';return new Intl.Collator(undefined,{numeric:true,sensitivity:'base'}).compare(av,bv)*sortDirection;});
 const selectedRows=[...prereqPanel.querySelectorAll('.ac-prereq-row-select')],selectPage=document.getElementById('ac-prereq-select-page'),bulkCount=document.getElementById('ac-prereq-bulk-count'),removeSelected=document.getElementById('ac-prereq-remove-selected'),clearSelection=document.getElementById('ac-prereq-clear-selection');function clearBulkSelection(){selectedRows.forEach(box=>box.checked=false);if(selectPage){selectPage.checked=false;selectPage.indeterminate=false;}updateBulkState();}function updateBulkState(){const selected=selectedRows.filter(box=>box.checked).length,visibleBoxes=selectedRows.filter(box=>!box.closest('tr').hidden),visibleSelected=visibleBoxes.filter(box=>box.checked).length;if(bulkCount)bulkCount.textContent=selected+' '+(selected===1?'record':'records')+' selected';if(removeSelected)removeSelected.disabled=selected===0;if(clearSelection)clearSelection.disabled=selected===0;if(selectPage){selectPage.checked=visibleBoxes.length>0&&visibleSelected===visibleBoxes.length;selectPage.indeterminate=visibleSelected>0&&visibleSelected<visibleBoxes.length;selectPage.disabled=visibleBoxes.length===0;}}selectedRows.forEach(box=>box.addEventListener('change',updateBulkState));selectPage?.addEventListener('change',()=>{selectedRows.forEach(box=>{if(!box.closest('tr').hidden)box.checked=selectPage.checked;});updateBulkState();});clearSelection?.addEventListener('click',clearBulkSelection);
 function drawPrereqs(){const q=(searchBox?.value||'').trim().toLowerCase(),matches=sortRows(rows.filter(row=>(allMode||row.dataset.courseId===selectedID)&&(!q||row.textContent.toLowerCase().includes(q)))),pages=Math.max(1,Math.ceil(matches.length/size));page=Math.min(Math.max(0,page),pages-1);const visible=new Set(matches.slice(page*size,(page+1)*size));matches.forEach(row=>table.tBodies[0].append(row));rows.forEach(row=>row.hidden=!visible.has(row));clearBulkSelection();empty.hidden=matches.length>0;empty.textContent=q?'No prerequisite records match this search.':(allMode?'No prerequisite records are available.':'No prerequisites are assigned to this course.');countLabel.textContent=matches.length?`Showing ${page*size+1}–${Math.min((page+1)*size,matches.length)} of ${matches.length} records`:'0 records';pager.replaceChildren();const addPage=(label,next,disabled,current)=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.disabled=disabled;if(current)b.className='current';b.addEventListener('click',()=>{page=next;drawPrereqs();});pager.append(b);};addPage('‹',page-1,page===0,false);for(let p=0;p<pages;p++){if(pages>7&&p>1&&p<pages-2&&Math.abs(p-page)>1){if(p===2||p===pages-3){const dots=document.createElement('span');dots.textContent='…';pager.append(dots);}continue;}addPage(String(p+1),p,false,p===page);}addPage('›',page+1,page>=pages-1,false);updateBulkState();}
 table.querySelectorAll('thead th').forEach((th,index)=>{const actionIndex=<?= $isFullAccess ? '4' : '3' ?>,selectIndex=<?= $isFullAccess ? '0' : '-1' ?>;if(index===actionIndex||index===selectIndex)return;const dataIndex=index-(selectIndex===0?1:0),label=th.textContent.trim(),button=document.createElement('button');button.type='button';button.textContent=label;button.addEventListener('click',()=>{if(sortIndex===dataIndex)sortDirection*=-1;else{sortIndex=dataIndex;sortDirection=1;}table.querySelectorAll('thead th').forEach(head=>head.removeAttribute('aria-sort'));th.setAttribute('aria-sort',sortDirection===1?'ascending':'descending');page=0;drawPrereqs();});th.replaceChildren(button);if(dataIndex===0){th.setAttribute('aria-sort','ascending');}});
 searchBox?.addEventListener('input',()=>{page=0;drawPrereqs();});showAll?.addEventListener('click',()=>{allMode=!allMode;showAll.setAttribute('aria-pressed',String(allMode));showAll.textContent=allMode?'▣ Selected Course Only':'☷ Show All Prerequisites';listHeading.textContent=allMode?'All Prerequisites':'Existing Prerequisites';page=0;drawPrereqs();});drawPrereqs();
 const addToggle=document.getElementById('ac-prereq-add-toggle'),addPanel=document.getElementById('ac-prereq-add-panel'),closeAdd=()=>{if(addPanel){addPanel.hidden=true;addToggle?.setAttribute('aria-expanded','false');}};addToggle?.addEventListener('click',()=>{addPanel.hidden=!addPanel.hidden;addToggle.setAttribute('aria-expanded',String(!addPanel.hidden));if(!addPanel.hidden)document.getElementById('ac-prereq-option-search')?.focus();});document.getElementById('ac-prereq-add-close')?.addEventListener('click',closeAdd);document.getElementById('ac-prereq-add-cancel')?.addEventListener('click',closeAdd);
 const optionSearch=document.getElementById('ac-prereq-option-search'),eligibleOptions=[...prereqPanel.querySelectorAll('#ac-prereq-option-list [data-option-search]')],ineligibleGroup=document.getElementById('ac-prereq-ineligible-group'),ineligibleOptions=[...(ineligibleGroup?.querySelectorAll('[data-option-search]')||[])],showIneligible=document.getElementById('ac-prereq-show-ineligible'),noOptions=document.getElementById('ac-prereq-no-options'),addSubmit=document.getElementById('ac-prereq-add-submit'),selectedCount=document.getElementById('ac-prereq-selected-count'),optionBoxes=[...prereqPanel.querySelectorAll('#ac-prereq-option-list input[type=checkbox],#ac-prereq-ineligible-group input[type=checkbox]:not(:disabled)')];function updateSelectedCount(){const total=optionBoxes.filter(box=>box.checked).length;if(selectedCount)selectedCount.textContent=total+' '+(total===1?'course':'courses')+' selected';if(addSubmit)addSubmit.disabled=total===0;}function filterOptions(){const q=(optionSearch?.value||'').trim().toLowerCase();let shown=0;eligibleOptions.forEach(option=>{const visible=!q||option.dataset.optionSearch.includes(q);option.hidden=!visible;if(visible)shown++;});ineligibleOptions.forEach(option=>{const visible=!!showIneligible?.checked&&(!q||option.dataset.optionSearch.includes(q));option.hidden=!visible;if(visible)shown++;});if(ineligibleGroup)ineligibleGroup.hidden=!showIneligible?.checked;if(noOptions)noOptions.hidden=shown>0;}optionSearch?.addEventListener('input',filterOptions);showIneligible?.addEventListener('change',filterOptions);optionBoxes.forEach(box=>box.addEventListener('change',updateSelectedCount));filterOptions();updateSelectedCount();
 prereqPanel.querySelectorAll('.ac-prereq-remove-form').forEach(form=>form.addEventListener('submit',event=>{const c=form.querySelector('[name="course_id"]').value,p=form.querySelector('[name="prereq_id"]').value;if(!window.confirm(`Remove ${p} — ${form.dataset.prereqName} as a prerequisite of ${c} — ${form.dataset.courseName}?`))event.preventDefault();}));
 document.getElementById('ac-prereq-bulk-form')?.addEventListener('submit',event=>{const total=selectedRows.filter(box=>box.checked).length;if(total<1){event.preventDefault();return;}if(!window.confirm(`Are you sure you want to remove these ${total} prerequisite ${total===1?'record':'records'}? The associated courses will not be deleted.`))event.preventDefault();});
}
const contactButton=document.getElementById('ac-contacts');if(contactButton)contactButton.addEventListener('click',()=>{const deptPanel=document.querySelector('[data-panel="departments"]'),hidden=deptPanel.classList.toggle('ac-hide-contact');contactButton.textContent=hidden?'Show Contact Details':'Hide Contact Details';});
const dept=document.querySelector('[data-panel="departments"]');if(dept)dept.querySelectorAll('td form').forEach(form=>{let d=document.createElement('details'),s=document.createElement('summary');s.textContent='Edit';form.parentNode.insertBefore(d,form);d.append(s,form);});
// Existing non-course tables retain their search and ten-row pagination.
panels.filter(p=>p.dataset.panel!=='courses'&&p.dataset.panel!=='prerequisites'&&p.dataset.panel!=='programs').forEach(panel=>panel.querySelectorAll('table').forEach(table=>{const rows=[...table.querySelectorAll('tr')].filter(r=>r.querySelector('td'));if(rows.length<2)return;const sorter=installAcademicSorting(table,rows),wrap=table.closest('.table-wrap')||table.parentElement,bar=document.createElement('div');bar.className='ac-tools';const input=document.createElement('input');input.type='search';input.placeholder='Search records';input.setAttribute('aria-label','Search records');const controls=document.createElement('span'),prev=document.createElement('button'),next=document.createElement('button'),status=document.createElement('span');prev.type=next.type='button';prev.textContent='Previous';next.textContent='Next';controls.append(prev,status,next);bar.append(input,controls);wrap.parentNode.insertBefore(bar,wrap);let page=0;function draw(){const matches=sorter.sort(rows.filter(r=>r.textContent.toLowerCase().includes(input.value.toLowerCase()))),pages=Math.max(1,Math.ceil(matches.length/10));page=Math.min(page,pages-1);const visible=new Set(matches.slice(page*10,(page+1)*10)),tbody=table.tBodies[0];matches.forEach(row=>tbody.append(row));rows.forEach(r=>r.hidden=!visible.has(r));status.textContent=' '+matches.length+' records · '+(page+1)+'/'+pages+' ';prev.disabled=page===0;next.disabled=page>=pages-1;}table.dataset.academicSortRefresh='';input.addEventListener('input',()=>{page=0;draw();});prev.addEventListener('click',()=>{page--;draw();});next.addEventListener('click',()=>{page++;draw();});table.querySelectorAll('.ac-sort-button').forEach(button=>button.addEventListener('click',draw));draw();}));
function installAcademicSorting(table,rows){
 const headerRow=table.querySelector('thead tr')||table.querySelector('tr');if(!headerRow)return {sort:list=>list};
 const columns=(table.dataset.academicSortDefault||'0').split(',').map(Number).filter(Number.isInteger),state=columns.map(index=>({index,direction:'asc'}));
 const collator=new Intl.Collator(undefined,{numeric:true,sensitivity:'base'}),headers=[...headerRow.children].filter(cell=>cell.tagName==='TH');
 const sync=()=>headers.forEach((th,index)=>{const active=state.find(item=>item.index===index);th.setAttribute('aria-sort',active?(active.direction==='asc'?'ascending':'descending'):'none');const button=th.querySelector('.ac-sort-button');if(button){button.setAttribute('aria-label','Sort by '+button.dataset.label+(active?' '+active.direction:' ascending'));button.querySelector('.ac-sort-indicator').textContent=active?(active.direction==='asc'?'↑':'↓'):'↕';}});
 headers.forEach((th,index)=>{const label=th.textContent.trim();if(/^actions?$/i.test(label))return;const button=document.createElement('button'),indicator=document.createElement('span');button.type='button';button.className='ac-sort-button';button.dataset.label=label;button.append(document.createTextNode(label+' '));indicator.className='ac-sort-indicator';indicator.setAttribute('aria-hidden','true');button.append(indicator);th.replaceChildren(button);button.addEventListener('click',()=>{const current=state[0],direction=current?.index===index&&state.length===1&&current.direction==='asc'?'desc':'asc';state.splice(0,state.length,{index,direction});sync();if(table.dataset.academicSortRefresh)window[table.dataset.academicSortRefresh]();});});
 sync();
 return {sort(list){return [...list].sort((left,right)=>{for(const item of state){const a=left.children[item.index]?.dataset.sortValue??left.children[item.index]?.textContent.trim()??'',b=right.children[item.index]?.dataset.sortValue??right.children[item.index]?.textContent.trim()??'',result=collator.compare(a,b);if(result!==0)return item.direction==='asc'?result:-result;}return 0;});}};
}
const courseRows=[...document.querySelectorAll('[data-course-row]')],search=document.getElementById('ac-course-search'),department=document.getElementById('ac-course-department'),level=document.getElementById('ac-course-level'),count=document.getElementById('ac-record-count'),pageButtons=document.getElementById('ac-page-buttons');let page=0;const pageSize=10,courseSorter=installAcademicSorting(document.querySelector('.ac-course-table'),courseRows);document.querySelector('.ac-course-table').dataset.academicSortRefresh='drawAcademicCourses';
function drawCourses(){const q=search.value.trim().toLowerCase(),matches=courseSorter.sort(courseRows.filter(r=>(!q||r.textContent.toLowerCase().includes(q))&&(!department.value||r.dataset.department===department.value)&&(!level.value||r.dataset.level===level.value))),pages=Math.max(1,Math.ceil(matches.length/pageSize));page=Math.min(Math.max(0,page),pages-1);const visible=new Set(matches.slice(page*pageSize,(page+1)*pageSize)),tbody=document.getElementById('ac-course-rows');matches.forEach(row=>tbody.append(row));courseRows.forEach(r=>r.hidden=!visible.has(r));if(!matches.length){let empty=document.getElementById('ac-course-empty');if(!empty){empty=document.createElement('tr');empty.id='ac-course-empty';empty.innerHTML='<td class="ac-empty" colspan="5">No courses match these filters.</td>';tbody.append(empty);}}else document.getElementById('ac-course-empty')?.remove();const first=matches.length?page*pageSize+1:0,last=Math.min((page+1)*pageSize,matches.length);count.textContent='Showing '+first+'–'+last+' of '+matches.length+' records';pageButtons.replaceChildren();const add=(label,target,disabled,current=false)=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.disabled=disabled;if(current)b.className='current';if(current)b.setAttribute('aria-current','page');b.addEventListener('click',()=>{page=target;drawCourses();});pageButtons.append(b);};add('Previous',page-1,page===0);for(let p=0;p<pages;p++){if(pages>7&&p>2&&p<pages-3&&Math.abs(p-page)>1){if(p===3||p===pages-4){const ellipsis=document.createElement('span');ellipsis.textContent='…';ellipsis.setAttribute('aria-hidden','true');pageButtons.append(ellipsis);}continue;}add(String(p+1),p,false,p===page);}add('Next',page+1,page>=pages-1);}
window.drawAcademicCourses=drawCourses;
[search,department,level].forEach(el=>el.addEventListener(el===search?'input':'change',()=>{page=0;drawCourses();}));drawCourses();
function bindCourseNameReview(form,fields,onState){
 const feedback=document.getElementById('ac-course-name-feedback'),reviewBox=document.getElementById('ac-course-name-review'),warningsList=document.getElementById('ac-course-name-warnings'),confirm=document.getElementById('ac-course-name-confirm');
 let state='idle',timer=null,controller=null,requestKey='';
 function show(message,type=''){feedback.textContent=message;feedback.className='ac-name-feedback'+(type?' '+type:'');}
 function isReady(){return state==='ok'||(state==='review'&&confirm.checked);}
 function notify(){if(onState)onState();}
 function check(){clearTimeout(timer);if(controller)controller.abort();if(confirm)confirm.checked=false;reviewBox.hidden=true;warningsList.replaceChildren();requestKey='';
  const deptValue=fields.department.value,levelValue=fields.level.value,nameValue=fields.name.value,descriptionValue=fields.description.value;
  if(!deptValue||!levelValue){state='idle';show('Choose a department and academic level first.');notify();return;}
  if(!nameValue.trim()){state='invalid';show('Course name is required.','error');notify();return;}
  state='checking';show('Checking course name…');notify();
  const key=[deptValue,levelValue,nameValue,descriptionValue,fields.courseID||''].join('\u0000');requestKey=key;
  timer=setTimeout(async()=>{controller=new AbortController();try{const url=new URL('academic_course_name_check.php',window.location.href);url.searchParams.set('department',deptValue);url.searchParams.set('level',levelValue);url.searchParams.set('name',nameValue);url.searchParams.set('description',descriptionValue);if(fields.courseID)url.searchParams.set('course_id',fields.courseID);const response=await fetch(url,{signal:controller.signal,headers:{Accept:'application/json'}});if(!response.ok)throw new Error('check failed');const result=await response.json();if(requestKey!==key)return;
   if(result.status==='invalid'){state='invalid';show((result.errors||['Course name is invalid.']).join(' '),'error');}
   else if(result.status==='duplicate'){state='invalid';show('This name already exists in this department and level: '+result.duplicate.course_ID+' — '+result.duplicate.course_Name+'.','error');}
   else if(result.status==='review'){state='review';show('Review the title warnings below. Confirm to continue.','warning');reviewBox.hidden=false;(result.warnings||[]).forEach(w=>{const li=document.createElement('li');li.textContent=w;warningsList.append(li);});if(result.similar?.length){const li=document.createElement('li');li.textContent='Similar existing titles: '+result.similar.map(s=>s.course_ID+' — '+s.course_Name).join('; ');warningsList.append(li);}}
   else if(result.status==='ok'){state='ok';show(result.unchanged?'Existing course name retained.':'No name conflicts found; academic fit was compared with the current department catalog.','valid');}
   else throw new Error('unexpected validation response');
   notify();
  }catch(error){if(error.name==='AbortError')return;state='error';show('Course name could not be validated. Try again before saving.','error');notify();}},350);
 }
 fields.name.addEventListener('input',check);fields.description.addEventListener('input',check);fields.department.addEventListener('change',check);fields.level.addEventListener('change',check);confirm?.addEventListener('change',notify);check();
 return {isReady,check};
}
const createForm=document.getElementById('ac-create-form');if(createForm){
 const dep=document.getElementById('dept_id'),lvl=document.getElementById('course_type'),num=document.getElementById('course_number'),prefix=document.getElementById('ac-course-prefix'),complete=document.getElementById('ac-course-id-complete'),status=document.getElementById('ac-course-id-status'),idControl=document.querySelector('.ac-id-control'),submit=document.getElementById('ac-create-submit'),description=document.getElementById('course_dsc'),descriptionCount=document.getElementById('ac-description-count');
 let timer=null,request=null,availability='idle',checkedID='',nameReview={isReady:()=>false};
 const setStatus=(text,state='')=>{status.replaceChildren();status.className='ac-course-id-status'+(state?' '+state:'');status.textContent=text;idControl.classList.toggle('is-available',state==='available');idControl.classList.toggle('is-error',state==='error');};
 const getID=()=>String(prefix.textContent==='—'?'':prefix.textContent)+num.value;
 const validNumber=()=>{const v=Number(num.value);return /^\d{3,4}$/.test(num.value)&&(lvl.value==='Undergraduate'?v>=1000&&v<=4999:(lvl.value==='Graduate'&&v>=5000&&v<=9999));};
 const updateSubmit=()=>{const fieldsValid=createForm.checkValidity()&&dep.value!==''&&lvl.value!==''&&validNumber();submit.disabled=!(fieldsValid&&availability==='available'&&checkedID===getID()&&nameReview.isReady());};
 const validateID=()=>{clearTimeout(timer);if(request)request.abort();availability='idle';checkedID='';complete.value='';const selected=dep.options[dep.selectedIndex],code=selected?.dataset.prefix||'';prefix.textContent=code||'—';lvl.disabled=!dep.value;num.disabled=!(dep.value&&lvl.value);if(!dep.value||!lvl.value){setStatus('');updateSubmit();return;}if(!num.value){setStatus('');updateSubmit();return;}if(!validNumber()){availability='invalid';setStatus(lvl.value==='Undergraduate'?'Enter a number from 1000 to 4999.':'Enter a number from 5000 to 9999.','error');updateSubmit();return;}const id=getID();complete.value=id;availability='checking';setStatus('Checking availability…');updateSubmit();timer=setTimeout(async()=>{request=new AbortController();try{const url=new URL('academic_course_check.php',window.location.href);url.searchParams.set('department',dep.value);url.searchParams.set('level',lvl.value);url.searchParams.set('number',num.value);const response=await fetch(url,{signal:request.signal,headers:{Accept:'application/json'}});if(!response.ok)throw new Error('check failed');const result=await response.json();if(getID()!==id)return;if(result.status==='available'){availability='available';checkedID=id;setStatus('✓ Course ID '+id+' is available.','available');}else if(result.status==='exists'){availability='exists';checkedID='';setStatus('✕ Course ID '+id+' already exists. Existing course: '+result.course_name+'.','error');if(result.suggestions?.length){const row=document.createElement('div');row.className='ac-suggestions';const label=document.createElement('span');label.textContent='Available numbers:';row.append(label);result.suggestions.slice(0,3).forEach(suggestion=>{const button=document.createElement('button');button.type='button';button.textContent=suggestion.slice(code.length);button.setAttribute('aria-label','Use suggested course number '+suggestion.slice(code.length));button.addEventListener('click',()=>{num.value=suggestion.slice(code.length);validateID();});row.append(button);});status.append(row);}}else throw new Error('invalid check');}catch(error){if(error.name==='AbortError')return;availability='error';setStatus('Availability could not be checked. Try again.','error');}updateSubmit();},250);updateSubmit();};
 nameReview=bindCourseNameReview(createForm,{name:document.getElementById('course_name'),description,department:dep,level:lvl,courseID:''},updateSubmit);
 dep.addEventListener('change',validateID);lvl.addEventListener('change',validateID);num.addEventListener('input',validateID);createForm.addEventListener('input',updateSubmit);createForm.addEventListener('change',updateSubmit);description.addEventListener('input',()=>{descriptionCount.textContent=String(description.value.length);});
 createForm.addEventListener('submit',event=>{if(submit.disabled||availability!=='available'||checkedID!==getID()){event.preventDefault();validateID();}});validateID();
}
const editForm=document.getElementById('ac-edit-form');if(editForm){
 const dept=document.getElementById('edit-course-department'),level=document.getElementById('edit-course-level'),name=document.getElementById('edit-course-name'),description=document.getElementById('edit-course-description'),credits=document.getElementById('edit-course-credits'),submit=document.getElementById('ac-edit-submit'),counter=document.getElementById('ac-edit-description-count'),num=document.getElementById('edit-course-number'),prefix=document.getElementById('edit-course-prefix'),complete=document.getElementById('edit-course-id-complete'),idControl=document.getElementById('edit-course-id-control'),idStatus=document.getElementById('ac-edit-course-id-status'),descriptionFeedback=document.getElementById('ac-edit-description-feedback');
 const originalID=editForm.querySelector('[name="existing_course_id"]').value,originalDepartment=dept.value,originalLevel=level.value,originalNumber=num.value,identityLocked=num.readOnly;
 let availability='idle',checkedID='',timer=null,request=null,nameReview={isReady:()=>false};
 const setIDStatus=(message,state='')=>{idStatus.replaceChildren();idStatus.className='ac-course-id-status'+(state?' '+state:'');idStatus.textContent=message;idControl.classList.toggle('is-available',state==='available');idControl.classList.toggle('is-error',state==='error');};
 const candidateID=()=>String(prefix.textContent==='—'?'':prefix.textContent)+num.value;
 const validNumber=()=>/^\d{3,4}$/.test(num.value)&&(level.value==='Undergraduate'?Number(num.value)>=1000&&Number(num.value)<=4999:(level.value==='Graduate'&&Number(num.value)>=5000&&Number(num.value)<=9999));
 const updatePrefix=()=>{prefix.textContent=dept.selectedOptions[0]?.dataset.prefix||'—';};
 function validateID(){clearTimeout(timer);if(request)request.abort();availability='idle';checkedID='';const candidate=candidateID(),sameID=candidate.toUpperCase()===originalID.toUpperCase()&&dept.value===originalDepartment&&level.value===originalLevel;
  if(identityLocked||sameID){complete.value=originalID;availability='available';checkedID=originalID;setIDStatus(identityLocked?'Course ID is retained and cannot be changed.':'Course ID '+originalID+' is available.','available');updateSubmit();return;}
  complete.value=candidate;if(!dept.value||!level.value){setIDStatus('Choose a department and academic level first.');updateSubmit();return;}
  if(!validNumber()){availability='invalid';setIDStatus(level.value==='Undergraduate'?'Enter a number from 1000 to 4999.':'Enter a number from 5000 to 9999.','error');updateSubmit();return;}
  availability='checking';setIDStatus('Checking Course ID…');updateSubmit();timer=setTimeout(async()=>{request=new AbortController();try{const url=new URL('academic_course_check.php',window.location.href);url.searchParams.set('department',dept.value);url.searchParams.set('level',level.value);url.searchParams.set('number',num.value);url.searchParams.set('course_id',originalID);const response=await fetch(url,{signal:request.signal,headers:{Accept:'application/json'}});if(!response.ok)throw new Error('ID check failed');const result=await response.json();if(candidateID()!==candidate)return;if(result.status==='available'){availability='available';checkedID=candidate;complete.value=candidate;setIDStatus('✓ Course ID '+candidate+' is available.','available');}else if(result.status==='exists'){availability='exists';setIDStatus('✕ Course ID '+candidate+' already exists.','error');if(result.suggestions?.length){const row=document.createElement('div');row.className='ac-suggestions';result.suggestions.slice(0,3).forEach(suggestion=>{const button=document.createElement('button');button.type='button';button.textContent=suggestion.slice((dept.selectedOptions[0]?.dataset.prefix||'').length);button.setAttribute('aria-label','Use suggested course number '+button.textContent);button.addEventListener('click',()=>{num.value=button.textContent;validateID();});row.append(button);});idStatus.append(row);}}else throw new Error('Invalid ID check response');}catch(error){if(error.name==='AbortError')return;availability='error';setIDStatus('Course ID could not be checked. Try again.','error');}updateSubmit();},250);}
 const placeholderDescription=()=>{const value=description.value.trim().replace(/\s+/g,' ').replace(/^[\p{P}\s]+|[\p{P}\s]+$/gu,'').toLowerCase();return /^(?:(?:this is )?(?:a )?test(?:ing)?(?: course| description)?|sample(?: course| description)?|dummy(?: course| description)?|placeholder(?: course| description)?|t\.?b\.?d\.?|to be determined|n\/?a|none|no description|course description|lorem ipsum|asdf)$/.test(value);};
 function updateSubmit(){const creditValue=Number(credits.value),descriptionPlaceholder=placeholderDescription();descriptionFeedback.textContent=descriptionPlaceholder?'Enter a meaningful course description or leave it blank.':'';descriptionFeedback.className='ac-name-feedback'+(descriptionPlaceholder?' error':'');const fieldsValid=dept.value!==''&&['Undergraduate','Graduate'].includes(level.value)&&Number.isInteger(creditValue)&&creditValue>=1&&creditValue<=6&&name.value.trim()!==''&&name.value.length<=255&&description.value.length<=500&&!descriptionPlaceholder;submit.disabled=!(fieldsValid&&availability==='available'&&checkedID.toUpperCase()===complete.value.toUpperCase()&&nameReview.isReady());}
 nameReview=bindCourseNameReview(editForm,{name,description,department:dept,level,courseID:originalID},updateSubmit);
 dept.addEventListener('change',()=>{updatePrefix();validateID();});level.addEventListener('change',validateID);num.addEventListener('input',validateID);editForm.addEventListener('input',updateSubmit);editForm.addEventListener('change',updateSubmit);description.addEventListener('input',()=>{counter.textContent=String(description.value.length);});
 editForm.addEventListener('submit',event=>{if(submit.disabled||availability!=='available'){event.preventDefault();validateID();}});
 const deleteForm=document.getElementById('ac-delete-course-form');deleteForm?.addEventListener('submit',event=>{const courseLabel=originalID+' — '+name.value.trim();if(!window.confirm('Delete course '+courseLabel+'? This cannot be undone. Courses with academic records cannot be deleted.'))event.preventDefault();});
 validateID();
}
const programTabButtons=[...document.querySelectorAll('[data-program-tab-button]')],programPanels=[...document.querySelectorAll('[data-program-panel]')];
function setProgramTab(name,updateURL=true){programPanels.forEach(panel=>panel.hidden=panel.dataset.programPanel!==name);programTabButtons.forEach(button=>{const active=button.dataset.programTabButton===name;button.classList.toggle('active',active);button.setAttribute('aria-selected',active?'true':'false');button.tabIndex=active?0:-1;});if(updateURL){const url=new URL(window.location.href);url.searchParams.set('tab','programs');url.searchParams.set('program_tab',name);if(name!=='create'){url.searchParams.delete('edit_program_type');url.searchParams.delete('edit_program_id');}history.replaceState(null,'',url);}}
programTabButtons.forEach((button,index)=>{button.addEventListener('click',()=>setProgramTab(button.dataset.programTabButton));button.addEventListener('keydown',event=>{if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;event.preventDefault();let next=index;if(event.key==='ArrowRight')next=(index+1)%programTabButtons.length;else if(event.key==='ArrowLeft')next=(index-1+programTabButtons.length)%programTabButtons.length;else if(event.key==='Home')next=0;else next=programTabButtons.length-1;programTabButtons[next].focus();setProgramTab(programTabButtons[next].dataset.programTabButton);});});
document.querySelectorAll('[data-program-create]').forEach(button=>button.addEventListener('click',()=>{const url=new URL(window.location.href);url.searchParams.set('tab','programs');url.searchParams.set('program_tab','create');url.searchParams.set('create_type',button.dataset.programCreate);url.searchParams.delete('edit_program_id');url.searchParams.delete('edit_program_type');window.location.assign(url);}));

const programForm=document.getElementById('ac-program-form');
if(programForm){
 const typeInput=document.getElementById('ac-program-type'),departmentInput=document.getElementById('ac-program-department'),idInput=document.getElementById('ac-program-id'),nameInput=document.getElementById('ac-program-name'),idStatus=document.getElementById('ac-program-id-status'),nameStatus=document.getElementById('ac-program-name-status'),idSuggestions=document.getElementById('ac-program-id-suggestions'),nameSuggestions=document.getElementById('ac-program-name-suggestions'),manualInput=document.getElementById('ac-program-manual-id'),generateButton=document.getElementById('ac-program-generate-id'),submitButton=document.getElementById('ac-program-submit'),editID=Number(programForm.querySelector('[name="edit_program_id"]')?.value||0);
 let timer=0,controller=null,availability=editID>0?'available':'idle',verifiedID=editID>0?String(editID):'',latestSuggestions=[];
 const showStatus=(element,message,state='')=>{element.textContent=message;element.className='ac-program-feedback'+(state?' is-'+state:'');};
 const clearSuggestions=element=>{element.replaceChildren();element.hidden=true;};
 const updateProgramSubmit=()=>{const hasCore=typeInput.value!==''&&departmentInput.value!==''&&idInput.value!==''&&Number(idInput.value)>0&&nameInput.value.trim()!=='';submitButton.disabled=!(programForm.checkValidity()&&hasCore&&availability==='available'&&verifiedID===String(idInput.value));};
 const renderIDSuggestions=items=>{latestSuggestions=items||[];clearSuggestions(idSuggestions);if(!latestSuggestions.length)return;idSuggestions.hidden=false;const label=document.createElement('span');label.textContent='Available IDs:';idSuggestions.append(label);latestSuggestions.forEach(id=>{const option=document.createElement('button');option.type='button';option.textContent=String(id);option.addEventListener('click',()=>{if(manualInput)manualInput.checked=true;idInput.readOnly=false;idInput.value=String(id);validateProgramID();});idSuggestions.append(option);});};
 const renderNameSuggestions=items=>{clearSuggestions(nameSuggestions);if(!items?.length){showStatus(nameStatus,'No existing program names found for this department.');return;}showStatus(nameStatus,'Suggestions from existing programs in this department.');nameSuggestions.hidden=false;items.forEach(name=>{const option=document.createElement('button');option.type='button';option.textContent=name;option.addEventListener('click',()=>{nameInput.value=name;nameInput.focus();updateProgramSubmit();});nameSuggestions.append(option);});};
 async function loadProgramMetadata(autoID=false){if(!typeInput.value||!departmentInput.value){availability='idle';verifiedID='';idInput.value=editID?String(editID):'';showStatus(idStatus,'Select a department to check IDs.');showStatus(nameStatus,'');clearSuggestions(idSuggestions);clearSuggestions(nameSuggestions);updateProgramSubmit();return;}showStatus(nameStatus,'Loading department suggestions…','checking');const url=new URL('academic_program_check.php',window.location.href);url.searchParams.set('type',typeInput.value);url.searchParams.set('dept_id',departmentInput.value);try{const response=await fetch(url,{headers:{Accept:'application/json'}});if(!response.ok)throw new Error('Program data request failed.');const data=await response.json();renderNameSuggestions(data.name_suggestions||[]);renderIDSuggestions(data.id_suggestions||[]);generateButton&&(generateButton.disabled=!(data.next_id));if(editID){availability='available';verifiedID=String(editID);showStatus(idStatus,'Existing numeric ID is retained.','available');updateProgramSubmit();return;}if(autoID&&manualInput&&!manualInput.checked&&data.next_id){idInput.value=String(data.next_id);validateProgramID();}else if(idInput.value){validateProgramID();}else{availability='idle';verifiedID='';showStatus(idStatus,data.next_id?'Suggested next ID: '+data.next_id+'.':'No available numeric IDs were found.');updateProgramSubmit();}}catch(error){availability='error';verifiedID='';showStatus(idStatus,'Program ID availability could not be checked. Try again.','error');showStatus(nameStatus,'Suggestions could not be loaded.','error');generateButton&&(generateButton.disabled=true);updateProgramSubmit();}}
 function validateProgramID(){clearTimeout(timer);controller?.abort();availability='idle';verifiedID='';const raw=idInput.value.trim();if(editID){availability='available';verifiedID=String(editID);showStatus(idStatus,'Existing numeric ID is retained.','available');updateProgramSubmit();return;}if(!typeInput.value||!departmentInput.value||!raw){showStatus(idStatus,'Select a department and enter a program ID.');updateProgramSubmit();return;}if(!/^[1-9][0-9]{0,9}$/.test(raw)||Number(raw)>2147483647){availability='invalid';showStatus(idStatus,'Enter a positive numeric ID.','error');updateProgramSubmit();return;}availability='checking';showStatus(idStatus,'Checking ID availability…','checking');updateProgramSubmit();timer=window.setTimeout(async()=>{controller=new AbortController();const url=new URL('academic_program_check.php',window.location.href);url.searchParams.set('type',typeInput.value);url.searchParams.set('dept_id',departmentInput.value);url.searchParams.set('id',raw);try{const response=await fetch(url,{signal:controller.signal,headers:{Accept:'application/json'}});if(!response.ok)throw new Error('ID check failed');const data=await response.json();if(raw!==idInput.value.trim())return;renderIDSuggestions(data.id_suggestions||[]);if(data.id_available===true){availability='available';verifiedID=raw;showStatus(idStatus,'Program ID '+raw+' is available.','available');}else if(data.id_available===false){availability='taken';showStatus(idStatus,'Program ID '+raw+' is already taken. Choose an available ID.','error');}else{availability='idle';verifiedID='';showStatus(idStatus,'Enter a program ID.');}}catch(error){if(error.name==='AbortError')return;availability='error';verifiedID='';showStatus(idStatus,'Program ID availability could not be checked. Try again.','error');}updateProgramSubmit();},200);updateProgramSubmit();}
 if(!editID){typeInput.addEventListener('change',()=>loadProgramMetadata(!manualInput?.checked));departmentInput.addEventListener('change',()=>loadProgramMetadata(!manualInput?.checked));idInput.addEventListener('input',validateProgramID);manualInput?.addEventListener('change',()=>{idInput.readOnly=!manualInput.checked;if(!manualInput.checked)loadProgramMetadata(true);else{availability='idle';verifiedID='';showStatus(idStatus,'Enter a numeric program ID.');updateProgramSubmit();}});generateButton?.addEventListener('click',()=>{if(latestSuggestions[0]){idInput.value=String(latestSuggestions[0]);validateProgramID();}});if(departmentInput.value)loadProgramMetadata(false);else showStatus(idStatus,'Select a department to check IDs.');}else{showStatus(idStatus,'Existing numeric ID is retained.','available');availability='available';verifiedID=String(editID);updateProgramSubmit();loadProgramMetadata(false);}
 nameInput.addEventListener('input',updateProgramSubmit);programForm.addEventListener('submit',event=>{if(submitButton.disabled){event.preventDefault();if(!editID)validateProgramID();}});
}

document.querySelectorAll('[data-delete-program]').forEach(form=>form.addEventListener('submit',event=>{const name=form.dataset.programName||'program',id=form.dataset.programId||'';if(!window.confirm('Delete '+name+' (ID '+id+')? Deletion is blocked when academic records depend on this program.'))event.preventDefault();}));
const programSelectorForm=document.getElementById('ac-requirement-program-select'),programTypeSelector=document.getElementById('ac-requirement-type'),programSelector=document.getElementById('ac-requirement-program'),programSearch=document.getElementById('ac-program-choice-filter');
programTypeSelector?.addEventListener('change',()=>programSelectorForm.requestSubmit());programSelector?.addEventListener('change',()=>programSelectorForm.requestSubmit());
programSearch?.addEventListener('input',()=>{const query=programSearch.value.trim().toLowerCase();[...programSelector.options].forEach((option,index)=>{if(index===0)return;option.hidden=!!query&&!option.dataset.search.includes(query);});});
const courseSearch=document.getElementById('ac-course-requirement-search'),courseOptions=[...document.querySelectorAll('[data-course-option]')],courseCheckboxes=courseOptions.map(option=>option.querySelector('input[type="checkbox"]')).filter(Boolean),courseCount=document.getElementById('ac-program-selected-count'),addRequirementSubmit=document.getElementById('ac-add-requirement-submit');
function updateRequirementSelection(){const selected=courseCheckboxes.filter(box=>box.checked).length;if(courseCount)courseCount.textContent=selected+' '+(selected===1?'course':'courses')+' selected';if(addRequirementSubmit)addRequirementSubmit.disabled=selected===0;}
courseSearch?.addEventListener('input',()=>{const query=courseSearch.value.trim().toLowerCase();courseOptions.forEach(option=>{option.hidden=!!query&&!option.dataset.search.includes(query);});});courseCheckboxes.forEach(box=>box.addEventListener('change',updateRequirementSelection));updateRequirementSelection();
const requirementChecks=[...document.querySelectorAll('.ac-requirement-row-check')],selectAllRequirements=document.getElementById('ac-select-all-requirements'),removeSelectedRequirements=document.getElementById('ac-remove-selected-requirements'),selectedRequirementLabel=document.getElementById('ac-requirement-selected-label');
function updateRequirementBulk(){const selected=requirementChecks.filter(box=>box.checked).length;if(selectedRequirementLabel)selectedRequirementLabel.textContent=selected+' selected';if(removeSelectedRequirements)removeSelectedRequirements.disabled=selected===0;if(selectAllRequirements){selectAllRequirements.checked=requirementChecks.length>0&&selected===requirementChecks.length;selectAllRequirements.indeterminate=selected>0&&selected<requirementChecks.length;}}
selectAllRequirements?.addEventListener('change',()=>{requirementChecks.forEach(box=>box.checked=selectAllRequirements.checked);updateRequirementBulk();});requirementChecks.forEach(box=>box.addEventListener('change',updateRequirementBulk));document.getElementById('ac-clear-requirement-selection')?.addEventListener('click',()=>{requirementChecks.forEach(box=>box.checked=false);if(selectAllRequirements)selectAllRequirements.checked=false;updateRequirementBulk();});
document.getElementById('ac-remove-requirements-form')?.addEventListener('submit',event=>{const count=requirementChecks.filter(box=>box.checked).length;if(count===0||!window.confirm('Remove '+count+' selected course requirement'+(count===1?'':'s')+'? The courses and program will not be deleted.'))event.preventDefault();});document.querySelectorAll('form[id$="-remove"]').forEach(form=>form.addEventListener('submit',event=>{const courseID=form.querySelector('[name="course_id"]')?.value||'';if(!window.confirm('Remove '+courseID+' from this program requirements list?'))event.preventDefault();}));
select(<?= json_encode($activeTab) ?>);
})();
</script>
