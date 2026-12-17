<!-- welcome -->
<div>
    <div class="tab-pane" id="welcomePane" style="border:0">
        <script type="text/javascript">
            tpPane = new WebFXTabPane(document.getElementById("welcomePane"), false);
        </script>

        <!-- home tab -->
        <div class="tab-page" id="tabhome">
            [+OnManagerWelcomePrerender+]
            <h2 class="tab">[+welcome_title+]</h2>
            <script type="text/javascript">tpPane.addTabPage(document.getElementById("tabhome"));</script>
            <div class="sectionHeader">[+site_name+]</div>
            <div class="sectionBody">
                <table>
                    <tr>
                        <td width="120" align="center" valign="top">
                            <img src='[+style_misc_path+]logo.png' alt='[+logo_slogan+]'/>
                        </td>
                        <td valign="top">
                            [+OnManagerWelcomeHome+]
                            <div class="dashboard-buttons">
                                [+iconNewDoc+]
                                [+iconResources+]
                                [+iconSearch+]
                                [+iconHelp+]
                            </div>
                            <div class="dashboard-buttons">
                                [+iconElements+]
                            </div>
                            <div class="dashboard-buttons">
                                [+iconFileManager+]
                                [+UserManagerIcon+]
                                [+WebUserManagerIcon+]
                            </div>
                            <div class="dashboard-buttons">
                                [+iconSettings+]
                                [+BackupIcon+]
                                [+iconEventLog+]
                                [+iconSysInfo+]
                            </div>
                            <!--+Modules+-->
                        </td>
                    </tr>
                </table>
            </div>
        </div>
        <!-- system check -->
        <div class="tab-page" id="tabcheck" style="display:[+config_display+];">
            <h2 class="tab" style="display:[+config_display+]"><strong class="alert">[+settings_config+]</strong></h2>
            <script type="text/javascript">tpPane.addTabPage(document.getElementById("tabcheck"));</script>
            <div class="sectionHeader">[+configcheck_title+]</div>
            <div class="sectionBody">
                <img src="[+style_icons_path+]error.png"/>
                [+config_check_results+]
            </div>
        </div>
        [+tabYourInfo+]
        [+tabOnlineUser+]
        [+OnManagerWelcomeRender+]
    </div>
</div>
