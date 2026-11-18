<!DOCTYPE html>
<!--[if IE 8]> <html lang="{{ Language::iso() }}" class="ie8 no-js"> <![endif]-->
<!--[if IE 9]> <html lang="{{ Language::iso() }}" class="ie9 no-js"> <![endif]-->
<!--[if !IE]><!-->
<html lang="{{ Language::iso() }}" class="no-js">
<!--<![endif]-->

<head>
    <meta charset="utf-8"/>
    <title>{{ Appearance::getSetting('server_name') }}</title>
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="app-version" content="{{ config('tobuli.version') }}">
    <meta name="app-build" content="{{ config('app.build') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="author" content="Seosmart Ecuador" />
    <meta name="copyright" content="Software desarrollado por Seosmart Ecuador" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <link rel="shortcut icon" href="{{ Appearance::getAssetFileUrl('favicon') }}"/>

    <!-- Bootstrap 3.3.5 (matches existing project) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/3.3.5/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" type="text/css" href="{{ asset_resource('assets/css/'.Appearance::getSetting('template_color').'.css') }}" />
    <link rel="stylesheet" href="{{ asset_resource('assets/css/mt-icons.css') }}">

    <style>
      :root{
        --navy-dark:   #0d2b52;
        --navy:        #123a6b;
        --navy-light:  #1a4a86;
        --blue-accent: #2f7bd1;
        --blue-soft:   #eaf2fc;
        --border-grey: #e3e7ee;
        --text-dark:   #23324a;
        --text-mute:   #7c8aa0;
        --ok-green:    #35b26f;
        --warn-orange: #f2a93b;
        --danger-red:  #e5484d;
      }

      html, body{
        height:100%;
        background:#f2f4f7;
        font-family:"Helvetica Neue", Arial, "PingFang SC", sans-serif;
        color:var(--text-dark);
        font-size:14px;
      }

      a{ cursor:pointer; }
      a:focus, a:hover{ text-decoration:none; }

      /* ============ TOP NAVBAR ============ */
      :root{
        --topnav-h:     64px;
        --brand-w:      240px;
        --ui-font:      14px;
        --ui-icon:      17px;
        --topnav-bg:    #0e4e9f;
        --topnav-hover: #0c3f88;
        --topnav-active:#0a2a5a;
      }
      .top-nav{
        height:var(--topnav-h);
        background:var(--topnav-bg);
        display:flex;
        align-items:stretch;
        padding:0;
        box-shadow:0 2px 4px rgba(0,0,0,.18);
        position:relative;
        z-index:50;
      }

    /* logo on a white panel flush with the left edge; sits on white M-sketch strokes drawn on the navbar colour (no white panel) */
    .brand-block{
      position:relative;
      width:var(--brand-w);
      margin:0;
      display:flex;
      align-items:center;
      justify-content:flex-start;
      padding:0 12px;
      flex-shrink:0;
      background:transparent;
      z-index:1;
    }
    .brand-block::before{
      content:"";
      position:absolute;
      top:0; bottom:0;
      left:0; right:0; /* sketch fills the whole logo area */
      background:none; /* old M-sketch removed */
      z-index:-1;
    }

      /* logo fills the white tab (scaled up or down, never distorted) */
      .brand-block img.logo-mark{
        display:block;
        height:calc(var(--topnav-h) * .6); /* logo sits on the sketch, left aligned */
        margin-left:4%;
        width:auto;
        max-width:100%;
        max-height:none;
        object-fit:contain;
      }
      .brand-block .brand-text{
        font-weight:700;
        font-size:var(--ui-font);
        letter-spacing:.5px;
        color:var(--navy);
        line-height:1.1;
      }
      .brand-block .brand-text small{
        display:block;
        font-size:9px;
        font-weight:600;
        color:var(--blue-accent);
        letter-spacing:1px;
      }

      .main-nav{
        display:flex;
        flex:1;
        min-width:0;
        margin:0;
        padding:0;
        list-style:none;
        justify-content:flex-end; /* menu starts from the right, like the objects page */
      }
      /* menu items, then the bell, then the account - all packed to the right */
      body.admin-layout .top-nav .main-nav.has-bell > li.nav-bell{ order:1 !important; margin-left:0 !important; }
      body.admin-layout .top-nav .main-nav.has-bell > li:last-child{ order:2 !important; margin-left:0 !important; }
      .main-nav > li{
        display:flex;
        align-items:stretch;
        color:#fff;
        font-size:var(--ui-font);
        position:relative;
      }
      .main-nav > li > a{
        display:flex;
        flex-direction:row;
        align-items:center;
        justify-content:center;
        gap:9px;
        height:100%;
        padding:0 20px;
        color:#fff;
        font-size:var(--ui-font);
        font-weight:400;
        white-space:nowrap;
        background:transparent;
        text-decoration:none;
        transition:background .15s ease;
      }
      .main-nav > li > a:hover,
      .main-nav > li > a:focus{ color:#fff; background:var(--topnav-hover); }
      .main-nav > li.active > a,
      .main-nav > li.open > a{
        background:var(--topnav-active);
        color:#fff;
        box-shadow:none;
      }
      .main-nav li .icon{ font-size:var(--ui-icon); line-height:1; color:#fff; }
      .main-nav li .caret{ border-top-color:currentColor; margin-left:2px; }
      /* the "icon content" class collides with the page .content wrapper rules */
      .main-nav .icon.content{ flex:0 0 auto !important; padding:0 !important; min-width:0; margin:0 !important; min-height:0 !important; }
      .main-nav > li > a > i[class=""],
      .main-nav > li > a > i.selected{ display:none; }

      /* account menu on the far right */
      .main-nav > li:last-child{
        margin-left:0;
        padding:0;
      }
      .main-nav > li:last-child > a{
        display:block;
        line-height:var(--topnav-h);
        max-width:230px;
        padding:0 40px 0 20px;
        overflow:hidden;
        text-overflow:ellipsis;
        font-weight:700;
        font-size:var(--ui-font);
        color:#fff;
      }
      .main-nav > li:last-child > a .caret{ display:none; }
      .main-nav > li:last-child::after{
        content:"";
        position:absolute;
        right:20px;
        top:50%;
        margin-top:-3px;
        border-left:7px solid transparent;
        border-right:7px solid transparent;
        border-top:8px solid #fff;
        pointer-events:none;
      }
      .main-nav > li:last-child > ul.dropdown-menu{ left:auto; right:0; }
      .main-nav > li > ul.dropdown-menu{
        top:100%;
        margin-top:0;
        border:none;
        border-radius:0 0 4px 4px;
        box-shadow:0 6px 16px rgba(0,0,0,.12);
        padding:6px 0;
        min-width:220px;
      }
      .main-nav > li > ul.dropdown-menu > li > a{
        padding:9px 16px;
        font-size:12.5px;
        color:var(--text-dark);
      }
      .main-nav > li > ul.dropdown-menu > li > a .icon{ margin-right:8px; color:var(--blue-accent); font-size:13px; }
      .main-nav > li > ul.dropdown-menu > li > a:hover{ background:var(--blue-soft); color:var(--navy); }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu{
        border:1px solid var(--border-grey);
        border-radius:4px;
        box-shadow:0 6px 16px rgba(0,0,0,.12);
        padding:6px 0;
        min-width:220px;
      }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a{
        padding:9px 16px;
        font-size:12.5px;
        color:var(--text-dark);
      }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a .icon{ margin-right:8px; color:var(--blue-accent); font-size:13px; }
      .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a:hover{ background:var(--blue-soft); color:var(--navy); }

      /* mobile nav toggle */
      .nav-toggle{
        display:none;
        background:transparent;
        border:none;
        cursor:pointer;
        margin-left:auto;
        padding:0 16px;
        outline:none;
      }
      .nav-toggle .icon-bar{
        display:block;
        width:20px;
        height:2px;
        background:#fff;
        border-radius:1px;
        margin:4px 0;
      }

      /* ============ APP BODY LAYOUT ============ */
      .app-body{
        display:flex;
        min-height:calc(100vh - var(--topnav-h) - 34px);
      }

      /* left sidebar — wide (icon + label), collapsible to a narrow icon strip */
      :root{ --rail-narrow-w:68px; }
      .icon-rail{ --rail-w:calc(var(--brand-w) + 4px); }
      .icon-rail{
        width:var(--rail-w);
        background:#fff;
        flex-shrink:0;
        display:flex;
        flex-direction:column;
        align-items:stretch;
        padding:10px 12px;
        border-right:1px solid var(--border-grey);
        box-sizing:border-box;
        transition:width .2s ease, padding .2s ease;
      }
      .icon-rail .rail-toggle{
        display:flex;
        align-items:center;
        gap:12px;
        width:100%;
        padding:10px 14px;
        margin:0 0 10px;
        border:none;
        border-bottom:1px solid var(--border-grey);
        border-radius:0;
        background:transparent;
        color:var(--text-mute);
        font-size:12px;
        font-weight:600;
        text-transform:uppercase;
        letter-spacing:.5px;
        cursor:pointer;
        outline:none;
        white-space:nowrap;
      }
      .icon-rail .rail-toggle:hover{ color:var(--navy); }
      .icon-rail .rail-toggle i{ font-size:16px; width:20px; text-align:center; flex-shrink:0; }
      .icon-rail .rail-toggle .rail-label{ flex:1; text-align:left; }

      .icon-rail .rail-item{
        display:flex;
        align-items:center;
        gap:12px;
        width:100%;
        padding:11px 14px;
        margin-bottom:6px;
        color:var(--text-dark);
        font-size:var(--ui-font);
        font-weight:600;
        border-radius:8px;
        text-decoration:none;
        white-space:nowrap;
        overflow:hidden;
        box-sizing:border-box;
      }
      .icon-rail .rail-item i{ font-size:var(--ui-icon); width:20px; text-align:center; flex-shrink:0; color:var(--text-mute); margin:0; }
      .icon-rail .rail-item .rail-label{ overflow:hidden; text-overflow:ellipsis; }
      .icon-rail .rail-item.active{ background:var(--blue-accent); color:#fff; box-shadow:0 4px 10px rgba(47,123,209,.35); }
      .icon-rail .rail-item.active i{ color:#fff; }
      .icon-rail .rail-item:hover:not(.active){ background:#f5f8fc; color:var(--navy); text-decoration:none; }
      .icon-rail .rail-item:hover:not(.active) i{ color:var(--blue-accent); }

      /* dropdown ("My report") */
      .rail-dropdown{
        position:relative;
        width:100%;
        margin-bottom:6px;
      }
      .rail-dropdown .rail-item{ margin-bottom:0; }
      .rail-dropdown .rail-item .rail-caret{ margin-left:auto; font-size:11px; width:auto; }
      .rail-dropdown .rail-item.active .rail-caret{ color:#fff; }

      /* submenu flies out to the right of the sidebar */
      .rail-dropdown .dropdown-menu{
        left:calc(100% + 12px);
        top:0;
        width:200px;
        border:1px solid var(--border-grey);
        border-radius:6px;
        box-shadow:0 6px 16px rgba(0,0,0,.14);
        padding:4px 0;
        background:#fff;
      }
      .rail-dropdown .dropdown-menu > li{
        display:block;
        margin:0;
      }
      .rail-dropdown .dropdown-menu > li > a{
        display:flex;
        align-items:center;
        gap:10px;
        text-align:left;
        padding:9px 14px;
        color:var(--text-dark);
        font-size:12.5px;
        font-weight:500;
        border-left:2px solid transparent;
        text-decoration:none;
        border-radius:0;
      }
      .rail-dropdown .dropdown-menu > li > a > i{
        font-size:13px;
        width:14px;
        text-align:center;
        color:var(--text-mute);
        margin:0;
        display:inline-block;
      }
      .rail-dropdown .dropdown-menu > li > a:hover,
      .rail-dropdown .dropdown-menu > li > a:focus{
        background:var(--blue-soft);
        color:var(--navy);
        text-decoration:none;
      }
      .rail-dropdown .dropdown-menu > li > a:hover > i{ color:var(--blue-accent); }
      .rail-dropdown .dropdown-menu > li.active > a{
        background:var(--blue-soft);
        color:var(--blue-accent);
        border-left-color:var(--blue-accent);
        font-weight:600;
        box-shadow:none;
      }
      .rail-dropdown .dropdown-menu > li.active > a > i{ color:var(--blue-accent); }

      /* ---- narrow (collapsed) state ---- */
      body.rail-narrow .icon-rail{ width:var(--rail-narrow-w); padding:10px 8px; }
      body.rail-narrow .icon-rail .rail-label,
      body.rail-narrow .icon-rail .rail-caret{ display:none; }
      body.rail-narrow .icon-rail .rail-toggle,
      body.rail-narrow .icon-rail .rail-item{ justify-content:center; padding-left:0; padding-right:0; gap:0; }
      body.rail-narrow .rail-dropdown .dropdown-menu{ left:calc(100% + 8px); }

      /* ============ CONTENT ============ */
      .content{
        flex:1;
        min-width:0;
      }
      .content .alert{
        border-radius:4px;
        box-shadow:0 1px 3px rgba(0,0,0,.06);
      }

      /* admin data panels */
      .content .panel-default{
        background:#fff;
        border:1px solid var(--border-grey);
        border-radius:6px;
        box-shadow:0 1px 3px rgba(0,0,0,.06);
        margin-bottom:20px;
      }
      .content .panel-default > .panel-heading{
        background:#fff;
        border-bottom:1px solid var(--border-grey);
        padding:16px 18px;
        border-radius:6px 6px 0 0;
      }
      .content .panel-default > .panel-heading .panel-title{
        font-size:14px;
        font-weight:700;
        color:var(--text-dark);
        line-height:34px;
      }
      .content .panel-form{
        display:flex;
        gap:10px;
        float:right;
      }
      .content .panel-form .form-group.search{ width:220px; margin-bottom:0; }
      .content .panel-form .form-control{
        border:1px solid var(--border-grey);
        border-radius:4px;
        font-size:12.5px;
        height:34px;
        box-shadow:none;
      }
      .content .panel-form .form-control:focus{
        border-color:var(--blue-accent);
        box-shadow:inset 0 1px 1px rgba(0,0,0,.06), 0 0 4px rgba(47,123,209,.25);
      }
      .content .panel-default > .panel-body{
        padding:14px;
        overflow-x:auto;
      }
      .content .table-list{
        margin-bottom:0;
      }
      .content .table-list > thead > tr > th{
        border-bottom:1px solid var(--border-grey);
        background:#f7f9fc;
        font-size:11.5px;
        font-weight:600;
        color:var(--text-mute);
        padding:12px 14px;
        white-space:nowrap;
      }
      .content .table-list > tbody > tr > td{
        padding:12px 14px;
        border-top:1px solid var(--border-grey);
        vertical-align:middle;
        white-space:nowrap;
        color:var(--text-dark);
      }
      .content .table-list > tbody > tr:hover{ background:#fafcff; }
      .content .table-list .checkbox label{ margin:0; }

      /* ============ COMMON TABLE DESIGN (all admin list tables, same look as Users) ============ */
      .content .panel-default > .panel-body[data-table],
      .content .panel-default > .panel-body:has(> .table-responsive){ padding:0; }
      .content .panel-default .table-responsive{ border:0; margin:0; }
      .content .panel-default .table-list{ border-collapse:separate; border-spacing:0; width:100%; }
      .content .panel-default .table-list > thead > tr > th{
        background:var(--mt-red-soft2, #fff5f6);
        color:#475569; font-size:11.5px; font-weight:700; text-transform:uppercase; letter-spacing:.04em;
        padding:12px 14px; border-top:0; border-bottom:1px solid #f6d5d9 !important; vertical-align:middle;
      }
      .content .panel-default .table-list > thead > tr > th a{ color:#475569; }
      .content .panel-default .table-list > tbody > tr > td{
        padding:12px 14px; border-top:0; border-bottom:1px solid #eef0f4; vertical-align:middle;
        color:#1f2937; font-size:13.5px;
      }
      .content .panel-default .table-list > tbody > tr:not(.row-table-inner){ transition:background .15s ease; }
      .content .panel-default .table-list > tbody > tr:not(.row-table-inner):hover > td{ background:#fafbfd; }
      .content .panel-default .table-list > tbody > tr:hover{ background:transparent; }
      .content .panel-default .table-list > tbody > tr.row-table-inner > td{ padding:0; border-bottom:0; background:#f8fafc; }
      .content .panel-default .table-list > tbody > tr.row-table-inner > td.in{ padding:10px 14px; border-bottom:1px solid #eef0f4; }
      .content .panel-default .table-list td.no-data{ text-align:center; padding:40px 10px !important; color:#6b7280; }

      /* status labels -> soft pills */
      .content .panel-default .table-list .label{
        display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px;
        font-size:11.5px; font-weight:700; line-height:1.2; letter-spacing:0; white-space:nowrap;
      }
      .content .panel-default .table-list .label:before{ content:''; width:6px; height:6px; border-radius:50%; background:currentColor; flex-shrink:0; }
      .content .panel-default .table-list .label-success{ background:#dcfce7; color:#15803d; }
      .content .panel-default .table-list .label-danger { background:#fee2e2; color:#dc2626; }
      .content .panel-default .table-list .label-info   { background:#e0e7ff; color:#4338ca; }
      .content .panel-default .table-list .label-primary{ background:#dbeafe; color:#1d4ed8; }
      .content .panel-default .table-list .label-warning{ background:#fef3c7; color:#b45309; }
      .content .panel-default .table-list .label-default{ background:#f1f5f9; color:#475569; }

      /* buttons inside rows (Pay, etc.) and action icons */
      .content .panel-default .table-list td .btn:not(.icon){ border-radius:8px; font-weight:700; }
      .content .panel-default .table-list td.actions{ white-space:nowrap; text-align:right; }
      .content .panel-default .table-list td.actions .btn.icon{
        width:32px; height:32px; border-radius:9px; border:1px solid #e3e7ee; background-color:#fff;
        background-position:center; margin-left:4px; transition:all .15s ease;
      }
      .content .panel-default .table-list td.actions .btn.icon:hover{ background-color:var(--mt-red-soft, #fdecee); border-color:var(--mt-red, #e11d2e); }
      .content .panel-default .table-list td.actions .dropdown-menu{ border-radius:10px; padding:6px; border:1px solid #e8ebf0; box-shadow:0 14px 30px -12px rgba(15,23,42,.3); }
      .content .panel-default .table-list td.actions .dropdown-menu > li > a{ border-radius:7px; padding:8px 12px; font-size:13px; }
      .content .panel-default .table-list td.actions .dropdown-menu > li > a:hover{ background:var(--mt-red-soft2, #fff5f6); color:var(--mt-red, #e11d2e); }

      /* table scrollbars: taller, in the red theme (all tables & report scroll areas) */
      .content .table-responsive,
      .content .panel-body,
      .content [class$="-scroll"],
      .content .off-body{
        scrollbar-width:auto;
        scrollbar-color:var(--mt-red, #e11d2e) #fde2e4;
      }
      .content .table-responsive::-webkit-scrollbar,
      .content .panel-body::-webkit-scrollbar,
      .content [class$="-scroll"]::-webkit-scrollbar,
      .content .off-body::-webkit-scrollbar{ height:14px; width:12px; }
      .content .table-responsive::-webkit-scrollbar-track,
      .content .panel-body::-webkit-scrollbar-track,
      .content [class$="-scroll"]::-webkit-scrollbar-track,
      .content .off-body::-webkit-scrollbar-track{ background:#fde2e4; border-radius:10px; }
      .content .table-responsive::-webkit-scrollbar-thumb,
      .content .panel-body::-webkit-scrollbar-thumb,
      .content [class$="-scroll"]::-webkit-scrollbar-thumb,
      .content .off-body::-webkit-scrollbar-thumb{
        background:linear-gradient(90deg, #f43f5e, var(--mt-red, #e11d2e));
        border-radius:10px; border:3px solid #fde2e4;
      }
      .content .table-responsive::-webkit-scrollbar-thumb:hover,
      .content .panel-body::-webkit-scrollbar-thumb:hover,
      .content [class$="-scroll"]::-webkit-scrollbar-thumb:hover,
      .content .off-body::-webkit-scrollbar-thumb:hover{ background:var(--mt-red-dark, #b8141f); }

      /* pagination bar under the table */
      .content .panel-default .nav-pagination{ display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:12px 16px; border-top:1px solid #eef0f4; }
      .content .panel-default .nav-pagination .pull-left{ float:none !important; }
      .content .panel-default .nav-pagination .pagination > li > a,
      .content .panel-default .nav-pagination .pagination > li > span{ border-radius:8px; margin-left:4px; border-color:#e3e7ee; color:#1f2937; }
      .content .panel-default .nav-pagination .pagination > .active > a,
      .content .panel-default .nav-pagination .pagination > .active > span{ background:var(--mt-red, #e11d2e); border-color:var(--mt-red, #e11d2e); color:#fff; }
      .content .panel-default .nav-pagination select.form-control{ border-radius:8px; }
      .nav-pagination{
        padding:12px 18px;
        border-top:1px solid var(--border-grey);
        overflow:hidden;
      }
      .nav-pagination .pagination{ margin:0; }
      .nav-pagination .pagination > li > a,
      .nav-pagination .pagination > li > span{
        border:1px solid var(--border-grey);
        color:var(--blue-accent);
        font-size:12px;
        padding:5px 10px;
      }
      .nav-pagination .pagination > .active > a,
      .nav-pagination .pagination > .active > a:hover{
        background:var(--blue-accent);
        border-color:var(--blue-accent);
      }

      /* ============ FOOTER ============ */
      #footer{
        height:34px;
        line-height:34px;
        background:#fff;
        border-top:1px solid var(--border-grey);
        font-size:11.5px;
        color:var(--text-mute);
      }
      #footer .container-fluid{ padding:0 20px; }

      /* scrollbars */
      ::-webkit-scrollbar{ width:6px; height:6px; }
      ::-webkit-scrollbar-thumb{ background:#d3dae5; border-radius:3px; }

      /* ============ RESPONSIVE ============ */
      /* placed LAST so these overrides actually win on small screens */
      @media (max-width: 1500px){
        :root{ --brand-w:220px; }
        .brand-block{ padding:0 12px; }
        .main-nav > li > a{ padding:0 14px; }
        .main-nav > li:last-child > a{ max-width:200px; padding-right:36px; }
      }
      @media (max-width: 1199px){
        :root{ --topnav-h:58px; --brand-w:190px; --ui-font:13px; --ui-icon:16px; }
        .brand-block{ margin:0 8px 0 0; padding:0 12px; }
        .main-nav > li > a{ padding:0 10px; gap:6px; }
        .main-nav > li:last-child > a{ max-width:160px; padding-right:32px; }
        .main-nav > li:last-child::after{ right:14px; }
      }
      @media (max-width: 991px){
        :root{ --brand-w:160px; --ui-font:12.5px; --ui-icon:15px; }
        .brand-block{ padding:0 12px; }
        .main-nav > li > a{ padding:0 8px; }
        .main-nav > li:last-child > a{ max-width:130px; }
      }
      @media (max-width: 767px){
        .nav-toggle{ display:block !important; }
        .top-nav{
          flex-wrap:nowrap !important;
          height:56px !important;
          min-height:56px !important;
          position:relative !important;
        }
        :root{ --topnav-h:56px; }
        .brand-block{
          width:auto !important;
          flex:1 !important;
          margin:0 !important;
          justify-content:flex-start !important;
        }
        .brand-block::before{ transform:none !important; border-radius:0 !important; bottom:0 !important; left:0 !important; right:auto !important; width:230px !important; box-shadow:none !important; filter:none !important; }
        .brand-block::after{ display:none !important; }
        .brand-block img.logo-mark{ height:calc(var(--topnav-h) * .6) !important; max-width:190px !important; margin-left:10px !important; }
        .main-nav{
          display:none !important;
          position:absolute !important;
          top:56px !important;
          left:0 !important;
          right:0 !important;
          width:100% !important;
          flex-direction:column !important;
          align-items:stretch !important;
          background:var(--navy-dark) !important;
          border-top:1px solid rgba(255,255,255,.08) !important;
          max-height:calc(100vh - 56px) !important;
          overflow-y:auto !important;
          z-index:1200 !important;
        }
        .top-nav.open .main-nav{ display:flex !important; }
        .main-nav > li{
          width:100% !important;
          border-right:none !important;
          border-bottom:1px solid rgba(255,255,255,.06) !important;
        }
        .main-nav > li > a{
          flex-direction:row !important;
          justify-content:flex-start !important;
          padding:13px 16px !important;
          gap:10px !important;
        }
        .main-nav li .icon{ font-size:15px !important; }
        .main-nav > li:last-child{
          margin-left:0 !important;
          width:100% !important;
          min-width:0 !important;
          padding:0 !important;
          border-left:none !important;
        }
        .main-nav > li:last-child > a{ display:flex !important; line-height:normal !important; max-width:none !important; flex-direction:row !important; justify-content:flex-start !important; }
        .main-nav > li:last-child::after{ display:none !important; }
        .main-nav > li{ flex-direction:column !important; }
        .main-nav > li > a{ font-size:14px !important; height:auto !important; }
        .main-nav > li > ul.dropdown-menu,
        .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu{
          position:static !important;
          float:none !important;
          box-shadow:none !important;
          border:none !important;
          border-radius:0 !important;
          background:rgba(255,255,255,.06) !important;
          min-width:0 !important;
          display:none !important;
        }
        .main-nav > li.open > ul.dropdown-menu,
        .main-nav > li > ul.dropdown-menu.show,
        .main-nav > li > ul.dropdown-menu > li.open > ul.dropdown-menu,
        .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu.show{ display:block !important; }
        .main-nav > li > ul.dropdown-menu > li > a,
        .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a{
          color:#e4ecf8 !important;
          padding-left:28px !important;
        }
        .main-nav > li > ul.dropdown-menu > li > a:hover,
        .main-nav > li > ul.dropdown-menu > li > ul.dropdown-menu > li > a:hover{ background:rgba(255,255,255,.12) !important; color:#fff !important; }
        .app-body{ flex-direction:column; min-height:calc(100vh - 56px - 34px); }
        .icon-rail{
          width:100%;
          align-items:center;
          flex-direction:row;
          justify-content:flex-start;
          padding:8px 10px;
          border-right:none;
          border-bottom:1px solid var(--border-grey);
          overflow-x:auto;
        }
        .icon-rail .rail-toggle{ display:none !important; }
        .icon-rail .rail-item{
          width:auto;
          display:flex;
          align-items:center;
          justify-content:flex-start !important;
          gap:6px !important;
          padding:8px 14px !important;
          margin-bottom:0;
          margin-right:8px;
          white-space:nowrap;
          flex-shrink:0;
        }
        .icon-rail .rail-item i{ font-size:15px; margin-bottom:0; }
        .icon-rail .rail-label{ display:inline !important; }
        body.rail-narrow .icon-rail{ width:100%; padding:8px 10px; }
        .rail-dropdown{ width:auto; margin-bottom:0; flex-shrink:0; }
        .rail-dropdown .dropdown-menu{ left:0; top:100%; width:auto; min-width:200px; }
        .content{ padding:12px 10px; }
        .content .panel-form{ float:none; flex-direction:column; }
        .content .panel-form .form-group.search{ width:100%; }
        .nav-pagination{ overflow-x:auto; }
      }
    </style>

    @yield('styles')
</head>

<body class="admin-layout">
@include('Frontend.Layouts.partials.page_loader')

<!-- ============ TOP NAVIGATION ============ -->
<div class="top-nav">
    <div class="brand-block" style="margin-top: -1px">
        @if ( Appearance::assetFileExists('logo') )
            <img class="logo-mark" src="{{ Appearance::getAssetFileUrl('logo') }}">
        @endif
    </div>
<script>
/* Trim transparent / white padding around the uploaded logo so it can fill the header tab.
   Safe: on any error (e.g. image from another domain) the original logo is left untouched. */
(function () {
    var img = document.querySelector('.brand-block img');
    if (!img) return;
    function trimLogo() {
        try {
            if (img.getAttribute('data-trimmed')) return;
            var w = img.naturalWidth, h = img.naturalHeight;
            if (!w || !h) return;
            var c = document.createElement('canvas'); c.width = w; c.height = h;
            var ctx = c.getContext('2d'); ctx.drawImage(img, 0, 0);
            var d = ctx.getImageData(0, 0, w, h).data, top = h, left = w, right = -1, bottom = -1;
            for (var y = 0; y < h; y++) {
                for (var x = 0; x < w; x++) {
                    var i = (y * w + x) * 4;
                    var empty = d[i + 3] < 12 || (d[i] > 245 && d[i + 1] > 245 && d[i + 2] > 245);
                    if (!empty) {
                        if (x < left) left = x; if (x > right) right = x;
                        if (y < top) top = y; if (y > bottom) bottom = y;
                    }
                }
            }
            if (right < 0) return;
            var cw = right - left + 1, ch = bottom - top + 1;
            if (cw * ch > w * h * 0.85) return; // nothing worth trimming
            var out = document.createElement('canvas'); out.width = cw; out.height = ch;
            out.getContext('2d').drawImage(c, left, top, cw, ch, 0, 0, cw, ch);
            img.setAttribute('data-trimmed', '1');
            img.src = out.toDataURL('image/png');
        } catch (e) {}
    }
    if (img.complete) trimLogo(); else img.addEventListener('load', trimLogo);
})();
</script>

    <button class="nav-toggle" type="button" id="navToggle">
        <span class="icon-bar"></span>
        <span class="icon-bar"></span>
        <span class="icon-bar"></span>
    </button>

    <ul class="main-nav">
        @if (app()->providerIsLoaded(\Staff\StaffServiceProvider::class) && \Staff\Roles::isStaff(Auth::user()))
            @include('staff::partials.nav')
        @else
        @include('Frontend.Layouts.partials.notification_bell', ['toastToggle' => true])
        {!! getNavigation() !!}
        @endif
    </ul>
</div>

<script>
    try { if (localStorage.getItem('mt_rail_narrow') === '1') document.body.classList.add('rail-narrow'); } catch (e) {}
</script>

@include('Frontend.Layouts.partials.theme_red')

<!-- ============ APP BODY ============ -->
<div class="app-body">

    <!-- left sidebar (collapsible) -->
    <div class="icon-rail" id="appRail">
        <button type="button" class="rail-toggle" id="railToggle" title="Collapse / expand menu">
            <i class="fa fa-bars"></i><span class="rail-label">Menu</span><i class="fa fa-angle-double-left rail-caret"></i>
        </button>
        @if (app()->providerIsLoaded(\Staff\StaffServiceProvider::class) && \Staff\Roles::isStaff(Auth::user()))
            @include('staff::partials.rail')
        @else
        @include('admin::Layouts.partials.rail_menu')
        @endif
        @include('Frontend.Layouts.partials.rail_watermark')
    </div>

    <div class="content">
        <div class="container-fluid">
            @if (Session::has('success'))
                <div class="alert alert-success">
                    {!! Session::get('success') !!}
                </div>
            @endif
            @if (Session::has('error'))
                <div class="alert alert-danger">
                    {!! Session::get('error') !!}
                </div>
            @endif

            @yield('content')
        </div>
    </div>

</div>

<div id="footer">
    <div class="container-fluid">
        <p>
            <span>{{ date('Y') }} &copy; {{ Appearance::getSetting('server_name') }}
            | v{{ config('tobuli.version') }}
            @if (Auth::User()->isAdmin())
                @if ( $limit = CustomFacades\Server::getDeviceLimit())
                     | {{ "1-$limit " . strtolower(trans('front.objects')) }}
                @endif

                | {{ trans('front.last_update') }}: {{ Formatter::time()->human(CustomFacades\Server::lastUpdate()) }}

                @if (CustomFacades\Server::isSpacePercentageWarning())
                    | <i style="color: red;">Server disk space is almost full</i>
                @endif

                @foreach(CustomFacades\Server::getMessages() as $message)
                    | {!! $message !!}
                @endforeach
            @endif
            </span>
        </p>
    </div>
</div>

@include('Frontend.Layouts.partials.trans')

<script src="{{ asset_resource('assets/js/core.js') }}"></script>
<script src="{{ asset_resource('assets/js/app.js') }}"></script>

@include('Frontend.Layouts.partials.app')

@if(config('fcm.web.enabled'))
<script src="{{ asset_resource('assets/js/web-push.js') }}" type="text/javascript"></script>
@endif

@yield('javascript')
@stack('javascript')

<script>
    $.ajaxSetup({cache: false});
    window.lang = {
        nothing_selected: '{{ trans('front.nothing_selected') }}',
        color: '{{ trans('validation.attributes.color') }}',
        from: '{{ trans('front.from') }}',
        to: '{{ trans('front.to') }}',
        add: '{{ trans('global.add') }}'
    };
    app.lang = {!! json_encode(Language::get()) !!};
    app.initSocket();

    $('#navToggle').on('click', function() {
        $('.top-nav').toggleClass('open');
        if(window.innerWidth <= 767) {
            $('.main-nav > li.dropdown.open').removeClass('open');
        }
    });

    if(window.innerWidth <= 767) {
        $(document).on('click', '.main-nav > li.dropdown > a', function(e) {
            var $li = $(this).parent();
            e.preventDefault(); e.stopPropagation();
            var isOpen = $li.hasClass('open');
            $('.main-nav > li.dropdown.open').not($li).removeClass('open');
            $li.toggleClass('open', !isOpen);
        });
    }

    // ---- Alert notifications on admin pages ----
    // The map page shows alert notifications from its position polling (objects/items_json).
    // Admin pages don't run that polling, so poll only for new events here and show them the same way:
    // browser notification + on-screen toast + alert sound.
    (function () {
        if (!window.app || !app.urls || !app.urls.check) return;

        var seen = {}, lastTime = null, interval = Math.max(parseInt(app.checkFrequency, 10) || 5, 5) * 1000;
        var lang = window.lang || {};

        // On / off switch for the on-screen alert pop-ups (kept in this browser; default is on)
        var TOAST_KEY = 'mt_admin_toast_alerts';
        function toastsOn() {
            try { return localStorage.getItem(TOAST_KEY) !== '0'; } catch (e) { return true; }
        }
        $('#mtToastToggle').prop('checked', toastsOn()).on('change', function () {
            var on = this.checked;
            try { localStorage.setItem(TOAST_KEY, on ? '1' : '0'); } catch (e) {}
            $(this).closest('.nav-bell-toast').toggleClass('is-off', !on).find('.nav-bell-toast-state').text(on ? 'On' : 'Off');
            if (!on && window.toastr) { try { toastr.clear(); } catch (e) {} }
        }).trigger('change');

        if (typeof Notification !== 'undefined' && Notification.permission === 'default') {
            try { Notification.requestPermission(); } catch (e) {}
        }

        function showEvent(ev) {
            var title = $('<div>').html(ev.message || 'Alert').text();
            var parts = [];
            if (ev.device && ev.device.name) parts.push((lang.device || 'Device') + ': ' + ev.device.name);
            if (ev.geofence && ev.geofence.name) parts.push((lang.geofence || 'Geofence') + ': ' + ev.geofence.name);
            if (ev.speed != null) parts.push((lang.speed || 'Speed') + ': ' + ev.speed);
            var body = $('<div>').html(parts.join(', ')).text();

            try {
                if (toastsOn() && app.notice && app.notice.info) {
                    var delay = (typeof ev.delay !== 'undefined' ? ev.delay : 5) * 1000;
                    app.notice.info($('<div>').text(title).html() + '<br>' + $('<div>').text(body).html(), {
                        backgroundColor: ev.color, timeOut: delay, extendedTimeOut: delay ? 1000 : 0, closeButton: true
                    });
                }
            } catch (e) {}

            try {
                if (typeof Notification !== 'undefined' && Notification.permission === 'granted') {
                    var opts = { body: body, icon: (app.urls && app.urls.asset ? app.urls.asset : '/') + 'images/push-icon.png' };
                    if (ev.id) opts.tag = 'mt-event-' + ev.id;   // same tag as the push -> one notification, not two
                    var n = new Notification(title, opts);
                    n.onclick = function () { window.focus(); };
                }
            } catch (e) {}

            try { if (ev.sound && toastsOn()) new Audio(ev.sound).play().catch(function () {}); } catch (e) {}   // no sound while pop-up alerts are off
        }

        function poll() {
            $.ajax({
                type: 'GET', dataType: 'json', url: app.urls.check,
                data: lastTime ? { time: lastTime } : {},
                success: function (res) {
                    if (!res) return;
                    var first = lastTime === null;
                    if (res.time) lastTime = res.time;
                    $.each(res.events || [], function (i, ev) {
                        if (!ev || seen[ev.id]) return;
                        seen[ev.id] = true;
                        if (!first) showEvent(ev); // don't replay events that happened before the page opened
                    });
                },
                complete: function () { setTimeout(poll, interval); }
            });
        }

        poll();
    })();

    // Sidebar collapse / expand (remembered per browser, shared with the map page)
    $('#railToggle').on('click', function () {
        var narrow = !document.body.classList.contains('rail-narrow');
        document.body.classList.toggle('rail-narrow', narrow);
        try { localStorage.setItem('mt_rail_narrow', narrow ? '1' : '0'); } catch (e) {}
        $('.rail-dropdown.open').removeClass('open');
    });

    // Rail "My report" dropdown — plain click toggle, independent of Bootstrap's dropdown JS
    (function () {
        var $rail = $('#railReportDropdown');

        $rail.on('click', '> .rail-item', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var isOpen = $rail.hasClass('open');
            $('.rail-dropdown.open').not($rail).removeClass('open');
            $rail.toggleClass('open', !isOpen);
        });

        // clicking an actual menu link closes the dropdown and lets navigation happen
        $rail.on('click', '.dropdown-menu a', function () {
            $rail.removeClass('open');
        });

        // click anywhere else closes it
        $(document).on('click', function (e) {
            if (!$(e.target).closest('#railReportDropdown').length) {
                $rail.removeClass('open');
            }
        });
    })();
</script>

<div class="modal" id="modalDeleteConfirm">
    <div class="contents">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-hidden="true">×</button>
                    <h3 class="modal-title thin" id="modalConfirmLabel">{{ trans('admin.delete') }}</h3>
                </div>
                <div class="modal-body">
                    <p>{{ trans('admin.do_delete') }}</p>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-main" onclick="modal_delete.del();">{{ trans('admin.yes') }}</button>
                    <button class="btn btn-side" data-dismiss="modal" aria-hidden="true">{{ trans('global.cancel') }}</button>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="modal" id="js-confirm-link" tabindex="-1" role="dialog" aria-labelledby="myModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-body">
                loading
            </div>
            <div class="modal-footer" style="margin-top: 0">
                <button type="button" value="confirm" class="btn btn-main submit js-confirm-link-yes">{{ trans('admin.confirm') }}</button>
                <button type="button" value="cancel" class="btn btn-side" data-dismiss="modal">{{ trans('admin.cancel') }}</button>
            </div>
        </div>
    </div>
</div>
<div class="modal" id="modalError">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">×</button>
                <h3 class="modal-title thin" id="modalErrorLabel">{{ trans('global.error_occurred') }}</h3>
            </div>
            <div class="modal-body">
                <p class="alert alert-danger"></p>
            </div>
            <div class="modal-footer">
                <button class="btn default" data-dismiss="modal" aria-hidden="true">{{ trans('global.close') }}</button>
            </div>
        </div>
    </div>
</div>

<div class="modal" id="modalSuccess">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-hidden="true">×</button>
                <h3 class="modal-title thin" id="modalSuccessLabel">{{ trans('global.warning') }}</h3>
            </div>
            <div class="modal-body">
                <p class="alert alert-success"></p>
            </div>
            <div class="modal-footer">
                <button class="btn default" data-dismiss="modal" aria-hidden="true">{{ trans('global.close') }}</button>
            </div>
        </div>
    </div>
</div>
@if(config('fcm.web.enabled'))
<script src="{{ asset_resource('assets/js/web-push.js') }}" type="text/javascript"></script>
@endif
@if (Auth::check() && Auth::User()->isAdmin())
@include('admin::Layouts.partials.system_alerts')
@endif
</body>
</html>