<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>MOTOTRACK GPS - Monitor</title>

<!-- Bootstrap 3.3.5 (matches existing project) -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/3.3.5/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">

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
    font-size:13px;
  }

  a{ cursor:pointer; }
  a:focus, a:hover{ text-decoration:none; }

  /* ============ TOP NAVBAR ============ */
  .top-nav{
    height:56px;
    background:var(--navy);
    display:flex;
    align-items:stretch;
    padding:0;
    box-shadow:0 1px 3px rgba(0,0,0,.15);
    position:relative;
    z-index:50;
  }
  .brand-block{
    width:230px;
    background:#fff;
    display:flex;
    align-items:center;
    padding:0 18px;
    flex-shrink:0;
  }
  .brand-block img.logo-mark{
    width:30px;
    height:30px;
    margin-right:8px;
  }
  .brand-block .brand-text{
    font-weight:700;
    font-size:15px;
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
  }
  .main-nav a{
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    color:#c4d3ea;
    width:100px;
    font-size:12px;
    gap:3px;
    border-right:1px solid rgba(255,255,255,.06);
  }
  .main-nav a i{ font-size:16px; }
  .main-nav a.active{
    background:var(--navy-dark);
    color:#fff;
    box-shadow:inset 0 -3px 0 var(--blue-accent);
  }
  .main-nav a:hover{ color:#fff; background:var(--navy-dark); }

  .nav-right{
    display:flex;
    align-items:center;
    padding:0 16px;
    gap:18px;
    color:#e4ecf8;
  }
  .nav-right .icon-btn{
    position:relative;
    color:#cfdcf0;
    font-size:16px;
  }
  .nav-right .icon-btn .badge-dot{
    position:absolute;
    top:-6px; right:-8px;
    background:var(--danger-red);
    color:#fff;
    border-radius:50%;
    width:9px; height:9px;
    border:1px solid var(--navy);
  }
  .nav-right .balance{
    display:flex;
    align-items:center;
    gap:5px;
    font-weight:600;
    color:#fff;
  }
  .nav-right .balance i{
    width:20px; height:20px; border-radius:50%;
    background:#f2b13b; color:#fff;
    display:inline-flex; align-items:center; justify-content:center;
    font-size:12px; font-style:normal;
  }
  .nav-right .account{
    display:flex; align-items:center; gap:6px;
    font-weight:600; color:#fff;
  }

  /* ============ APP BODY LAYOUT ============ */
  .app-body{
    display:flex;
    height:calc(100vh - 56px);
  }

  /* side icon rail */
  .icon-rail{
    width:82px;
    background:var(--navy);
    flex-shrink:0;
    display:flex;
    flex-direction:column;
    align-items:center;
    padding-top:14px;
  }
  .icon-rail .rail-item{
    width:100%;
    text-align:center;
    padding:14px 0;
    color:#a9bede;
    font-size:11px;
  }
  .icon-rail .rail-item i{
    display:block;
    font-size:20px;
    margin-bottom:5px;
  }
  .icon-rail .rail-item.active{
    background:#f2f4f7;
    color:var(--navy);
    border-radius:10px 0 0 10px;
    margin-right:-1px;
  }
  .icon-rail .rail-item:hover{ color:#fff; }

  /* panels wrapper */
  .panels{
    display:flex;
    flex:1;
    min-width:0;
  }

  .panel{
    background:#fff;
    border-right:1px solid var(--border-grey);
    display:flex;
    flex-direction:column;
    min-width:0;
  }
  .panel-header{
    padding:14px 16px 10px;
    font-size:14px;
    font-weight:700;
    color:var(--text-dark);
    flex-shrink:0;
  }

  /* ---- Account list panel ---- */
  .panel-accounts{ width:260px; }
  .search-box{
    position:relative;
    margin:0 14px 12px;
  }
  .search-box input{
    width:100%;
    border:1px solid var(--border-grey);
    background:#f7f9fc;
    border-radius:4px;
    padding:7px 30px 7px 10px;
    font-size:12px;
  }
  .search-box i{
    position:absolute;
    right:10px; top:9px;
    color:var(--text-mute);
    font-size:12px;
  }
  .account-tree{
    overflow-y:auto;
    flex:1;
    padding-bottom:10px;
  }
  .account-tree .tree-node{
    display:flex;
    align-items:center;
    gap:8px;
    padding:7px 14px;
    color:#3d4b63;
    font-size:12.5px;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
  }
  .account-tree .tree-node .caret{
    width:12px; font-size:10px; color:var(--text-mute);
  }
  .account-tree .tree-node i.avatar{
    color:var(--blue-accent);
    font-size:14px;
  }
  .account-tree .tree-node.root{
    background:var(--blue-soft);
    font-weight:700;
    color:var(--navy);
    border-left:3px solid var(--blue-accent);
  }
  .account-tree .tree-node.active{
    background:var(--blue-soft);
  }
  .account-tree .tree-node:hover{ background:#f5f8fc; cursor:pointer; }
  .account-tree .tree-node.group i.avatar{ color:#f2b13b; }

  /* ---- Device list panel ---- */
  .panel-devices{ width:330px; }
  .devices-toolbar{ padding:0 14px 10px; flex-shrink:0; }
  .btn-add-group{
    width:100%;
    text-align:left;
    border:1px dashed #c4d3ea;
    background:#fff;
    color:var(--blue-accent);
    border-radius:4px;
    padding:7px 10px;
    font-size:12.5px;
    font-weight:600;
  }
  .btn-add-group:hover{ background:var(--blue-soft); }

  .stats-row{
    display:flex;
    align-items:center;
    gap:14px;
    padding:10px 14px;
    border-bottom:1px solid var(--border-grey);
    font-size:12px;
    color:var(--text-mute);
    flex-shrink:0;
  }
  .stats-row .pill{
    background:#eef1f6;
    border-radius:3px;
    padding:2px 8px;
    color:var(--text-dark);
    font-weight:600;
  }
  .stats-row .stat i{ margin-right:3px; }
  .stats-row .stat.on i{ color:var(--ok-green); }
  .stats-row .stat.fav i{ color:var(--danger-red); }
  .stats-row .stat.speed i{ color:var(--blue-accent); }
  .stats-row .spacer{ flex:1; }
  .stats-row .tool-icon{ color:var(--text-mute); font-size:14px; margin-left:4px; }
  .stats-row .tool-icon:hover{ color:var(--navy); }

  .group-header{
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:9px 14px;
    background:#f7f9fc;
    border-bottom:1px solid var(--border-grey);
    font-size:12.5px;
    font-weight:600;
    color:var(--text-dark);
    flex-shrink:0;
  }
  .group-header i.fa-chevron-down{ font-size:10px; margin-right:6px; color:var(--text-mute); }

  .device-list{
    overflow-y:auto;
    flex:1;
  }
  .device-item{
    display:flex;
    align-items:flex-start;
    gap:10px;
    padding:12px 14px;
    border-bottom:1px solid var(--border-grey);
  }
  .device-item:hover{ background:#f7f9fc; }
  .device-item .dev-icon{
    width:36px; height:36px;
    border-radius:50%;
    display:flex; align-items:center; justify-content:center;
    color:#fff;
    font-size:16px;
    flex-shrink:0;
  }
  .device-item .dev-icon.online{ background:var(--navy); }
  .device-item .dev-icon.offline{ background:#c8ced8; }

  .device-item .dev-main{ flex:1; min-width:0; }
  .device-item .dev-name-row{
    display:flex;
    align-items:baseline;
    justify-content:space-between;
  }
  .device-item .dev-name{
    font-weight:700;
    font-size:13px;
    color:var(--text-dark);
  }
  .device-item .dev-name.inactive{ color:var(--text-mute); font-weight:600; }
  .device-item .dev-time{
    font-size:11px;
    color:var(--text-mute);
  }
  .device-item .dev-status-row{
    margin-top:6px;
    display:flex;
    align-items:center;
    justify-content:space-between;
  }
  .device-item .speed-pill{
    font-size:11px;
    font-weight:700;
    padding:1px 7px;
    border-radius:3px;
    color:#fff;
  }
  .speed-pill.orange{ background:var(--warn-orange); }
  .speed-pill.green{ background:var(--ok-green); }
  .speed-pill.grey{ background:#c8ced8; color:#fff; }

  .dev-actions{
    display:flex;
    gap:10px;
    color:var(--text-mute);
    font-size:13px;
  }
  .dev-actions i:hover{ color:var(--blue-accent); cursor:pointer; }
  .device-item.inactive .dev-actions{ color:#d3d9e2; }

  .panel-collapse-handle{
    position:absolute;
    top:50%;
    width:14px; height:44px;
    background:#fff;
    border:1px solid var(--border-grey);
    border-radius:0 4px 4px 0;
    display:flex; align-items:center; justify-content:center;
    color:var(--text-mute);
    font-size:10px;
    z-index:5;
  }

  /* ---- Map panel ---- */
  .panel-map{
    flex:1;
    position:relative;
    background:#bfe0e8;
    overflow:hidden;
  }
  .map-canvas{
    position:absolute;
    inset:0;
    background:linear-gradient(180deg,#c9e6ee 0%, #a9d4e0 100%);
  }
  .continent{
    position:absolute;
    background:#e9e4d3;
    box-shadow:inset 0 0 0 1px rgba(0,0,0,.03);
  }

  .map-search{
    position:absolute;
    top:14px; left:14px;
    display:flex;
    z-index:10;
  }
  .map-search input{
    width:230px;
    border:1px solid var(--border-grey);
    border-radius:3px 0 0 3px;
    padding:8px 10px;
    font-size:12.5px;
    background:#fff;
  }
  .map-search .btn-search{
    background:#fff;
    border:1px solid var(--border-grey);
    border-left:none;
    border-radius:0 3px 3px 0;
    padding:0 12px;
    color:var(--text-mute);
  }
  .map-layer-select{
    position:absolute;
    top:14px; left:256px;
    z-index:10;
    background:#fff;
    border:1px solid var(--border-grey);
    border-radius:3px;
    padding:8px 12px;
    font-size:12.5px;
    display:flex; align-items:center; gap:20px;
    color:var(--text-dark);
  }

  .map-alert{
    position:absolute;
    top:0; right:0;
    width:340px;
    background:#fff;
    border:1px solid var(--border-grey);
    border-top:3px solid var(--warn-orange);
    box-shadow:0 4px 14px rgba(0,0,0,.12);
    padding:12px 34px 12px 14px;
    z-index:20;
  }
  .map-alert .alert-title{
    font-weight:700;
    color:#c0392b;
    font-size:13px;
    margin-bottom:4px;
  }
  .map-alert .alert-title i{ margin-right:6px; }
  .map-alert .alert-body{
    font-size:12px;
    color:var(--text-dark);
  }
  .map-alert .alert-body a{ color:var(--blue-accent); font-weight:600; }
  .map-alert .close-x{
    position:absolute;
    top:8px; right:10px;
    color:var(--text-mute);
    font-size:13px;
  }

  .map-tools{
    position:absolute;
    top:14px; right:14px;
    display:flex;
    flex-direction:column;
    gap:8px;
    z-index:10;
  }
  .map-tools .tool{
    width:34px; height:34px;
    background:#fff;
    border:1px solid var(--border-grey);
    border-radius:4px;
    display:flex; align-items:center; justify-content:center;
    color:var(--text-mute);
    box-shadow:0 1px 3px rgba(0,0,0,.06);
  }
  .map-tools .tool.active{ background:var(--blue-accent); color:#fff; border-color:var(--blue-accent); }
  .map-tools .tool:hover{ color:var(--navy); }

  .map-zoom{
    position:absolute;
    bottom:70px; right:14px;
    display:flex; flex-direction:column;
    z-index:10;
    box-shadow:0 1px 3px rgba(0,0,0,.06);
    border-radius:4px;
    overflow:hidden;
  }
  .map-zoom .zoom-btn{
    width:34px; height:34px;
    background:#fff;
    border-bottom:1px solid var(--border-grey);
    display:flex; align-items:center; justify-content:center;
    color:var(--text-dark);
    font-size:16px;
    font-weight:700;
  }
  .map-zoom .zoom-btn:last-child{ border-bottom:none; }

  .map-scale{
    position:absolute;
    bottom:14px; left:14px;
    display:flex; flex-direction:column; gap:4px;
    z-index:10;
  }
  .map-scale .scale-bar{
    background:rgba(255,255,255,.9);
    border:1px solid var(--border-grey);
    padding:3px 10px;
    font-size:11px;
    color:var(--text-dark);
    border-radius:2px;
  }

  .refresh-select{
    position:absolute;
    bottom:14px; left:170px;
    z-index:10;
  }
  .refresh-select select{
    border:1px solid var(--border-grey);
    border-radius:3px;
    padding:6px 10px;
    font-size:12px;
    background:#fff;
    color:var(--text-dark);
  }

  .map-toast{
    position:absolute;
    bottom:14px; right:14px;
    background:rgba(20,20,20,.75);
    color:#fff;
    font-size:11px;
    padding:6px 10px;
    border-radius:3px;
    z-index:10;
  }

  /* scrollbars */
  .account-tree::-webkit-scrollbar, .device-list::-webkit-scrollbar{ width:6px; }
  .account-tree::-webkit-scrollbar-thumb, .device-list::-webkit-scrollbar-thumb{
    background:#d3dae5; border-radius:3px;
  }
</style>
</head>
<body>

<!-- ============ TOP NAVIGATION ============ -->
<div class="top-nav">
  <div class="brand-block">
    <img class="logo-mark" src="https://cdn-icons-png.flaticon.com/512/684/684908.png" onerror="this.style.display='none'">
    <div class="brand-text">MOTOTRACK<small>G P S</small></div>
  </div>

  <div class="main-nav">
    <a class="active" href="#"><i class="fa fa-map-marker"></i>Monitor</a>
    <a href="#"><i class="fa fa-bar-chart"></i>Report</a>
    <a href="#"><i class="fa fa-microchip"></i>Device</a>
    <a href="#"><i class="fa fa-user"></i>Account</a>
    <a href="#"><i class="fa fa-video-camera"></i>Video</a>
    <a href="#"><i class="fa fa-car"></i>Fleet</a>
  </div>

  <div class="nav-right">
    <a class="icon-btn"><i class="fa fa-search"></i></a>
    <a class="icon-btn"><i class="fa fa-bell"></i><span class="badge-dot"></span></a>
    <div class="balance"><i>৳</i> 38</div>
    <div class="account">MOTOTrac... <i class="fa fa-caret-down"></i></div>
  </div>
</div>

<!-- ============ APP BODY ============ -->
<div class="app-body">

  <!-- left icon rail -->
  <div class="icon-rail">
    <div class="rail-item active"><i class="fa fa-car"></i>Objects</div>
    <div class="rail-item"><i class="fa fa-bell-o"></i>Alerts</div>
    <div class="rail-item"><i class="fa fa-map-o"></i>Tracks</div>
    <div class="rail-item"><i class="fa fa-share-alt"></i>Multi-track</div>
    <div class="rail-item"><i class="fa fa-desktop"></i>TS.Monit...</div>
  </div>

  <div class="panels">

    <!-- ===== Account list panel ===== -->
    <div class="panel panel-accounts">
      <div class="panel-header">Account List</div>
      <div class="search-box">
        <input type="text" placeholder="Please enter the full customer name or a...">
        <i class="fa fa-search"></i>
      </div>
      <div class="account-tree">
        <div class="tree-node root"><span class="caret"><i class="fa fa-caret-down"></i></span><i class="fa fa-user avatar"></i> MOTOTRACK GPS(Stock714/Total2126)</div>
        <div class="tree-node active"><span class="caret"></span><i class="fa fa-user avatar"></i> A.S.M Anisur Rahman Khan(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Abdullah Al Mahdi(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Abul Molla(5/5)</div>
        <div class="tree-node group"><span class="caret"><i class="fa fa-caret-right"></i></span><i class="fa fa-users avatar"></i> Adarsho Group(17/18)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> ADL(120/120)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> ADL DEMO(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> AKHIL CHANDRA HALDAR(2/2)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Akramul Hasan(2/2)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Al Ali Agro Industry(2/2)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Al-Bakara Travels(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Arif Traders(3/3)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Ashraful Islam(1/1)</div>
        <div class="tree-node group"><span class="caret"></span><i class="fa fa-users avatar"></i> AutoTrack GPS(68/68)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Bakul Sardar(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> BARUN DAS(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Basudev Saha(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Bhai Bhai Variety Store(1/1)</div>
        <div class="tree-node"><span class="caret"></span><i class="fa fa-user avatar"></i> Bismillah Motors(6/6)</div>
      </div>
    </div>

    <!-- ===== Device list panel ===== -->
    <div class="panel panel-devices">
      <div class="panel-header">MOTOTRACK GPS(Stock714/Total2126)</div>

      <div class="devices-toolbar">
        <div class="search-box" style="margin:0 0 10px;">
          <input type="text" placeholder="Please enter the device name or IMEI">
          <i class="fa fa-search"></i>
        </div>
        <button class="btn-add-group"><i class="fa fa-plus-circle"></i> Add group</button>
      </div>

      <div class="stats-row">
        <span class="pill">All 714</span>
        <span class="stat on"><i class="fa fa-caret-up"></i>0</span>
        <span class="stat fav"><i class="fa fa-heart"></i>0</span>
        <span class="stat speed"><i class="fa fa-signal"></i>13</span>
        <span class="spacer"></span>
        <i class="fa fa-eye-slash tool-icon"></i>
        <i class="fa fa-filter tool-icon"></i>
        <i class="fa fa-sort-amount-asc tool-icon"></i>
        <i class="fa fa-refresh tool-icon"></i>
      </div>

      <div class="group-header">
        <span><i class="fa fa-chevron-down"></i>Default group(714)</span>
        <span><i class="fa fa-eye-slash" style="margin-right:10px;color:var(--text-mute);"></i><i class="fa fa-ellipsis-v" style="color:var(--text-mute);"></i></span>
      </div>

      <div class="device-list">

        <div class="device-item">
          <div class="dev-icon offline"><i class="fa fa-car"></i></div>
          <div class="dev-main">
            <div class="dev-name-row">
              <span class="dev-name">JC270-03128</span>
              <span class="dev-time" style="color:var(--danger-red);">5day+</span>
            </div>
            <div class="dev-time">2026-09-10 13:21:47</div>
            <div class="dev-status-row">
              <span></span>
              <span class="dev-actions">
                <i class="fa fa-volume-up"></i>
                <i class="fa fa-heart-o"></i>
                <i class="fa fa-pencil"></i>
                <i class="fa fa-map-marker"></i>
                <i class="fa fa-eye-slash"></i>
              </span>
            </div>
          </div>
        </div>

        <div class="device-item">
          <div class="dev-icon online"><i class="fa fa-car"></i></div>
          <div class="dev-main">
            <div class="dev-name-row">
              <span class="dev-name">PB704-58266</span>
            </div>
            <div class="dev-status-row">
              <span class="speed-pill orange">30.7</span>
              <span class="dev-actions">
                <i class="fa fa-heart-o"></i>
                <i class="fa fa-pencil"></i>
                <i class="fa fa-map-marker"></i>
                <i class="fa fa-eye-slash"></i>
              </span>
            </div>
          </div>
        </div>

        <div class="device-item">
          <div class="dev-icon online"><i class="fa fa-car"></i></div>
          <div class="dev-main">
            <div class="dev-name-row">
              <span class="dev-name">PB704C-32053</span>
            </div>
            <div class="dev-status-row">
              <span class="speed-pill orange">30.7</span>
              <span class="dev-actions">
                <i class="fa fa-heart-o"></i>
                <i class="fa fa-pencil"></i>
                <i class="fa fa-map-marker"></i>
                <i class="fa fa-eye-slash"></i>
              </span>
            </div>
          </div>
        </div>

        <div class="device-item">
          <div class="dev-icon online"><i class="fa fa-car"></i></div>
          <div class="dev-main">
            <div class="dev-name-row">
              <span class="dev-name">PB705-08071</span>
            </div>
            <div class="dev-status-row">
              <span class="speed-pill green">87.1</span>
              <span class="dev-actions">
                <i class="fa fa-heart-o"></i>
                <i class="fa fa-pencil"></i>
                <i class="fa fa-map-marker"></i>
                <i class="fa fa-eye-slash"></i>
              </span>
            </div>
          </div>
        </div>

        <div class="device-item inactive">
          <div class="dev-icon offline"><i class="fa fa-car"></i></div>
          <div class="dev-main">
            <div class="dev-name-row">
              <span class="dev-name inactive">GT06S-81936</span>
              <span class="dev-time">Inactive</span>
            </div>
            <div class="dev-status-row">
              <span></span>
              <span class="dev-actions">
                <i class="fa fa-ellipsis-v"></i>
              </span>
            </div>
          </div>
        </div>

      </div>
    </div>

    <!-- ===== Map panel ===== -->
    <div class="panel panel-map">
      <div class="map-canvas">
        <!-- simplified stylised landmasses -->
        <div class="continent" style="top:8%; left:8%; width:16%; height:14%; border-radius:40% 60% 55% 45%;"></div>
        <div class="continent" style="top:20%; left:20%; width:10%; height:22%; border-radius:50% 40% 60% 50%;"></div>
        <div class="continent" style="top:8%; left:35%; width:20%; height:16%; border-radius:30% 60% 40% 60%;"></div>
        <div class="continent" style="top:22%; left:38%; width:14%; height:34%; border-radius:40% 40% 60% 60%;"></div>
        <div class="continent" style="top:8%; left:52%; width:30%; height:22%; border-radius:25% 45% 35% 55%;"></div>
        <div class="continent" style="top:28%; left:55%; width:14%; height:26%; border-radius:45% 35% 55% 45%;"></div>
        <div class="continent" style="top:38%; left:76%; width:16%; height:16%; border-radius:50%;"></div>
      </div>

      <div class="map-search">
        <input type="text" placeholder="Please enter address">
        <button class="btn-search"><i class="fa fa-search"></i></button>
      </div>
      <div class="map-layer-select">Default <i class="fa fa-caret-down"></i></div>

      <div class="map-alert">
        <i class="fa fa-times close-x"></i>
        <div class="alert-title"><i class="fa fa-bell"></i>ACC OFF</div>
        <div class="alert-body">ঢাকা মেট্রো ট ২২-৭৯৬৮(... <a href="#">View Processing</a></div>
      </div>

      <div class="map-tools">
        <div class="tool"><i class="fa fa-map-marker"></i></div>
        <div class="tool"><i class="fa fa-expand"></i></div>
        <div class="tool active"><i class="fa fa-search-plus"></i></div>
        <div class="tool"><i class="fa fa-th-large"></i></div>
        <div class="tool"><i class="fa fa-briefcase"></i></div>
        <div class="tool"><i class="fa fa-arrows-alt"></i></div>
      </div>

      <div class="map-zoom">
        <div class="zoom-btn">+</div>
        <div class="zoom-btn">&minus;</div>
      </div>

      <div class="map-scale">
        <div class="scale-bar">3000 km</div>
        <div class="scale-bar">2000 mi</div>
      </div>

      <div class="refresh-select">
        <select>
          <option>20s</option>
          <option>10s</option>
          <option>30s</option>
          <option>60s</option>
        </select>
      </div>

      <div class="map-toast">Battery status: fully charged 100%</div>
    </div>

  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/2.2.4/jquery.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/twitter-bootstrap/3.3.5/js/bootstrap.min.js"></script>
</body>
</html>