<?php /* Libello palette — "Botanical Library"
   #AB8C99 mauve | #5E233C burgundy | #525844 olive | #CDBF98 beige | #886945 brown | #533B26 dark brown
   Overrides Bootstrap's default blue/green/red/yellow so every component follows the palette. */ ?>
<style id="libello-palette">
:root {
    --lb-mauve:    #AB8C99;
    --lb-burgundy: #5E233C;
    --lb-olive:    #525844;
    --lb-beige:    #CDBF98;
    --lb-brown:    #886945;
    --lb-bark:     #533B26;

    --bs-primary:   #5E233C; --bs-primary-rgb:   94,35,60;
    --bs-secondary: #886945; --bs-secondary-rgb: 136,105,69;
    --bs-success:   #525844; --bs-success-rgb:   82,88,68;
    --bs-danger:    #A33550; --bs-danger-rgb:    163,53,80;
    --bs-warning:   #CDBF98; --bs-warning-rgb:   205,191,152;
    --bs-info:      #AB8C99; --bs-info-rgb:      171,140,153;
    --bs-dark:      #533B26; --bs-dark-rgb:      83,59,38;
    --bs-link-color: #5E233C; --bs-link-hover-color: #3F1628;
    --bs-body-color: #533B26;
}
/* Buttons */
.btn-primary   { --bs-btn-bg:#5E233C; --bs-btn-border-color:#5E233C; --bs-btn-hover-bg:#733050; --bs-btn-hover-border-color:#733050; --bs-btn-active-bg:#3F1628; --bs-btn-active-border-color:#3F1628; --bs-btn-disabled-bg:#5E233C; --bs-btn-disabled-border-color:#5E233C; --bs-btn-color:#fff; --bs-btn-hover-color:#fff; }
.btn-secondary { --bs-btn-bg:#886945; --bs-btn-border-color:#886945; --bs-btn-hover-bg:#725836; --bs-btn-hover-border-color:#725836; --bs-btn-active-bg:#533B26; --bs-btn-active-border-color:#533B26; --bs-btn-color:#fff; --bs-btn-hover-color:#fff; }
.btn-success   { --bs-btn-bg:#525844; --bs-btn-border-color:#525844; --bs-btn-hover-bg:#434836; --bs-btn-hover-border-color:#434836; --bs-btn-active-bg:#363a2b; --bs-btn-active-border-color:#363a2b; --bs-btn-color:#fff; --bs-btn-hover-color:#fff; }
.btn-danger    { --bs-btn-bg:#A33550; --bs-btn-border-color:#A33550; --bs-btn-hover-bg:#862a41; --bs-btn-hover-border-color:#862a41; --bs-btn-active-bg:#6e2236; --bs-btn-active-border-color:#6e2236; --bs-btn-color:#fff; --bs-btn-hover-color:#fff; }
.btn-warning   { --bs-btn-bg:#CDBF98; --bs-btn-border-color:#CDBF98; --bs-btn-hover-bg:#bfae7d; --bs-btn-hover-border-color:#bfae7d; --bs-btn-active-bg:#b09e6c; --bs-btn-active-border-color:#b09e6c; --bs-btn-color:#533B26; --bs-btn-hover-color:#533B26; }
.btn-info      { --bs-btn-bg:#AB8C99; --bs-btn-border-color:#AB8C99; --bs-btn-hover-bg:#977a88; --bs-btn-hover-border-color:#977a88; --bs-btn-color:#fff; --bs-btn-hover-color:#fff; }
.btn-dark      { --bs-btn-bg:#533B26; --bs-btn-border-color:#533B26; --bs-btn-hover-bg:#3e2c1c; --bs-btn-hover-border-color:#3e2c1c; }
.btn-outline-primary   { --bs-btn-color:#5E233C; --bs-btn-border-color:#5E233C; --bs-btn-hover-bg:#5E233C; --bs-btn-hover-border-color:#5E233C; --bs-btn-hover-color:#fff; --bs-btn-active-bg:#3F1628; --bs-btn-active-border-color:#3F1628; }
.btn-outline-secondary { --bs-btn-color:#886945; --bs-btn-border-color:#CDBF98; --bs-btn-hover-bg:#886945; --bs-btn-hover-border-color:#886945; --bs-btn-hover-color:#fff; --bs-btn-active-bg:#725836; --bs-btn-active-border-color:#725836; }
.btn-outline-success   { --bs-btn-color:#525844; --bs-btn-border-color:#525844; --bs-btn-hover-bg:#525844; --bs-btn-hover-border-color:#525844; --bs-btn-hover-color:#fff; --bs-btn-active-bg:#434836; --bs-btn-active-border-color:#434836; }
.btn-outline-danger    { --bs-btn-color:#A33550; --bs-btn-border-color:#A33550; --bs-btn-hover-bg:#A33550; --bs-btn-hover-border-color:#A33550; --bs-btn-hover-color:#fff; --bs-btn-active-bg:#862a41; --bs-btn-active-border-color:#862a41; }
.btn-outline-warning   { --bs-btn-color:#886945; --bs-btn-border-color:#CDBF98; --bs-btn-hover-bg:#CDBF98; --bs-btn-hover-border-color:#CDBF98; --bs-btn-hover-color:#533B26; }
/* Alerts */
.alert-success { --bs-alert-color:#363a2b; --bs-alert-bg:#E6E9DC; --bs-alert-border-color:#C5CBB2; }
.alert-danger  { --bs-alert-color:#6e2236; --bs-alert-bg:#F6E1E6; --bs-alert-border-color:#E3B5C0; }
.alert-warning { --bs-alert-color:#6a5230; --bs-alert-bg:#F4EFE0; --bs-alert-border-color:#DDD3B4; }
.alert-info    { --bs-alert-color:#5f4553; --bs-alert-bg:#F3ECEF; --bs-alert-border-color:#DCC9D2; }
/* Text / background helpers */
.text-primary { color:#5E233C !important; } .text-success { color:#525844 !important; } .text-danger { color:#A33550 !important; }
.text-warning { color:#886945 !important; } .text-info { color:#AB8C99 !important; }
.text-muted, .text-body-secondary { color:#8a7a6a !important; }
.bg-primary { background-color:#5E233C !important; } .bg-success { background-color:#525844 !important; }
.bg-danger  { background-color:#A33550 !important; } .bg-warning { background-color:#CDBF98 !important; color:#533B26 !important; }
.bg-info    { background-color:#AB8C99 !important; } .bg-secondary { background-color:#886945 !important; } .bg-dark { background-color:#3F1628 !important; }
.badge.bg-warning { color:#533B26 !important; }
.border-primary { border-color:#5E233C !important; } .border-success { border-color:#525844 !important; } .border-danger { border-color:#A33550 !important; }
/* Forms, pagination, misc */
.form-control:focus, .form-select:focus { border-color:#886945; box-shadow:0 0 0 .22rem rgba(136,105,69,.22); }
.form-check-input:checked { background-color:#5E233C; border-color:#5E233C; }
.form-check-input:focus { border-color:#AB8C99; box-shadow:0 0 0 .22rem rgba(171,140,153,.3); }
.page-link { color:#5E233C; } .page-link:hover { color:#3F1628; background:#F4EFE0; }
.page-item.active .page-link { background:#5E233C; border-color:#5E233C; color:#fff; }
.progress-bar { background-color:#5E233C; }
.table > :not(caption) > * > * { border-bottom-color:#E8E0C8; }
.table-hover > tbody > tr:hover > * { --bs-table-hover-bg: rgba(171,140,153,.12); }
.table-striped > tbody > tr:nth-of-type(odd) > * { --bs-table-striped-bg: rgba(205,191,152,.14); }
.table-success { --bs-table-bg:#E6E9DC; } .table-danger { --bs-table-bg:#F6E1E6; } .table-warning { --bs-table-bg:#F4EFE0; }
::selection { background:#AB8C99; color:#fff; }
</style>
