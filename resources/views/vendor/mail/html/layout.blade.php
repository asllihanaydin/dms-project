<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>KÖKSAN DMS</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 640px) {
.inner-body {
width: 100% !important;
border-radius: 0 !important;
}
.footer {
width: 100% !important;
}
.content-cell {
padding: 24px 20px !important;
}
.header-band {
padding: 20px !important;
}
.brand-badge {
display: none !important;
}
}

@media only screen and (max-width: 500px) {
.button {
width: 100% !important;
text-align: center !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body>

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" style="padding: 28px 12px;">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">

<!-- Email Card -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="620" cellpadding="0" cellspacing="0" role="presentation">
<!-- Corporate Top Accent Bar -->
<tr>
<td class="accent-bar" height="4" style="font-size: 0; line-height: 0;">&nbsp;</td>
</tr>

<!-- Corporate Header inside Card -->
{!! $header ?? '' !!}

<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
