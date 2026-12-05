[+JScripts+]
<form
        name="mutate"
        id="mutate"
        class="content"
        method="post"
        enctype="multipart/form-data"
        action="index.php"
        onsubmit="documentDirty=false;"
        novalidate[+tree_document_attr+]
>
    <input type="hidden" name="a" value="[+a+]"/>
    <input type="hidden" name="id" value="[+id+]"/>
    <input type="hidden" name="mode" value="[+mode+]"/>
    <input type="hidden" name="MAX_FILE_SIZE" value="[+upload_maxsize+]"/>
    <input type="hidden" name="newtemplate" value=""/>
    <input type="hidden" name="pid" value="[+pid+]"/>
    <input type="submit" name="save" class="hidden"/>
    [+OnDocFormPrerender+]

    <fieldset id="create_edit">
        <h1 class="[+class+]"[+page_title_attr+]>[+title+][+(ID:%s)+]</h1>

        [+actionButtons+]

        [+draftAdoptFailedNotice+]

        <div class="sectionBody">
            <div class="tab-pane" id="documentPane">
                [+content+]
                [+OnDocFormRender+]
            </div><!--div class="tab-pane" id="documentPane"-->
        </div><!--div class="sectionBody"-->
    </fieldset>
    <script>
        tpSettings = new WebFXTabPane(document.getElementById('documentPane'), [+remember_last_tab+]);
    </script>
</form>
[+OnRichTextEditorInit+]
