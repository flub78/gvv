<!-- VIEW: application/views/bs_footer.php -->
<?php
$CI =& get_instance();
$CI->load->library('Banniere_club');
$footer_css = 'background-color: ' . $CI->banniere_club->couleur()
    . '; color: ' . $CI->banniere_club->couleur_titre() . ';';
?>
<footer class="container-fluid p-3 mt-3 text-center" style="<?= htmlspecialchars($footer_css, ENT_QUOTES, 'UTF-8') ?>">
    <p>
        <?= $this->lang->line("gvv_copyright") ?>
        <?= $this->lang->line("gvv_generated") ?>
    </p>
</footer>

<script type="text/javascript">
    <!--
    $(document).ready(function() {
        // Prevent double-submission on slow networks: disable submit buttons after first click.
        // setTimeout defers the disable until after the browser has collected form data,
        // so named submit buttons (name="button") are still included in the POST payload.
        // We check isDefaultPrevented() inside the timeout so that client-side validation
        // (which calls e.preventDefault()) keeps the button enabled on error.
        $('form').on('submit', function(e) {
            var $btns = $(this).find('button[type="submit"], input[type="submit"]');
            setTimeout(function() {
                var prevented = e.isDefaultPrevented() ||
                    (e.originalEvent && e.originalEvent.defaultPrevented);
                if (!prevented) {
                    $btns.prop('disabled', true);
                }
            }, 0);
        });

        // Export d'une liste filtrée (voir filtre_exports()). Les autres
        // boutons du même formulaire, comme le gel, ne sont pas concernés.
        $(document).on('click', '[data-export-filtre] a, '
                + '[data-export-filtre] :submit', function (e) {
            var exporte = $(this).is('a')
                || /^(csv|xlsx|pdf)$/i.test(this.value);
            var message = $(this).closest('[data-export-filtre]')
                .attr('data-export-filtre');
            if (exporte && !confirm(message)) {
                e.preventDefault();
            }
        });

        // notre code ici
        $(".jbutton").button();
        // Tableaux DataTables d'un onglet caché : recalculer les colonnes quand l'onglet s'affiche.
        $(document).on('shown.bs.tab', function () {
            if ($.fn.dataTable && typeof $.fn.dataTable.tables === 'function') {
                $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
            } else if ($.fn.dataTable && typeof $.fn.dataTable.fnTables === 'function') {
                $.each($.fn.dataTable.fnTables(true), function () {
                    $(this).dataTable().fnAdjustColumnSizing(false);
                });
            }
        });
        // Barres d'onglets en une rangée : amener l'onglet actif en vue sur écran étroit.
        document.querySelectorAll('.nav-tabs').forEach(function (bar) {
            var active = bar.querySelector('.nav-link.active');
            if (active && bar.scrollWidth > bar.clientWidth) {
                // Positions à l'écran : indépendant des parents positionnés, et sans
                // défilement vertical de la page (contrairement à scrollIntoView).
                bar.scrollLeft += active.getBoundingClientRect().left - bar.getBoundingClientRect().left - 16;
            }
        });

        var execute = function() {
            //$("#dialog").parent().hide();
            $("#dialog").dialog("close");
        };
        var cancel = function() {
            alert("Cancel")
        };
        var dialogOpts = {
            modal: true,
            buttons: {
                "Ok": execute
            }
        };
        $("#dialog").dialog(dialogOpts);

        $(".datepicker").datepicker({
            changeYear: true,
            yearRange: "1930:2030"
        });

        // Pre-fix DataTables state was saved under a key with no page path
        // (e.g. "DT_DataTables_Table_0"), shared by every listing page. New
        // keys always embed the path (e.g. "DT_DataTables_Table_0_/planeur/page"),
        // so any leftover pathless "DT_" key is an orphan from before the fix.
        try {
            for (var i = localStorage.length - 1; i >= 0; i--) {
                var k = localStorage.key(i);
                if (k && k.indexOf('DT_') === 0 && k.indexOf('/') === -1) {
                    localStorage.removeItem(k);
                }
            }
        } catch(e) {}

$('.datatable').dataTable({
            "bFilter": true,
            "bPaginate": true,
            "iDisplayLength": 100,
            "bStateSave": true,
            "fnStateSave": function(oSettings, oState) {
                try {
                    var key = 'DT_' + oSettings.sInstance + '_' + window.location.pathname;
                    localStorage.setItem(key, JSON.stringify(oState));
                } catch(e) {}
            },
            "fnStateLoad": function(oSettings) {
                try {
                    var key = 'DT_' + oSettings.sInstance + '_' + window.location.pathname;
                    var data = localStorage.getItem(key);
                    return data ? JSON.parse(data) : null;
                } catch(e) {
                    return null;
                }
            },
            "bSort": true,
            "bInfo": true,
            "bJQueryUI": true,
            "bRetrieve": false,
            "bAutoWidth": false,
            "sPaginationType": "full_numbers",
            "search": {
                "caseInsensitive": true
            },
            "oLanguage": olanguage,

            // Add the page length menu options
            "aLengthMenu": [
                [10, 25, 50, 100, 500, 1000, -1],
                [10, 25, 50, 100, 500, 1000, "Tous les"]
            ],
            "fnDrawCallback": highlightSearchCallback
        });

        // "bFilter": true,
        // "iDisplayLength": 100,
        // "bStateSave": false,
        // "bSort": true,
        // "bInfo": true,
        // "bJQueryUI": true,
        // "bRetrieve": false,
        // "bAutoWidth": true,
        // "scrollY": "500px", // Add this for vertical scrolling
        // "scrollCollapse": true, // Add this to collapse when less data
        // "search": {
        //     "caseInsensitive": true
        // },
        // "oLanguage": olanguage,

        $('.datatable_nopaging').dataTable({
            "bFilter": true,
            "bPaginate": false,
            "iDisplayLength": -1,
            "bStateSave": true,
            "bSort": true,
            "bInfo": true,
            "bJQueryUI": true,
            "bRetrieve": false,
            "bAutoWidth": false,
            "search": {
                "caseInsensitive": true
            },
            "oLanguage": olanguage,
            "fnDrawCallback": highlightSearchCallback
        });

        $('.datatable_500').dataTable({
            "bFilter": true,
            "bPaginate": false,
            "scrollY": "500px", // Add this for vertical scrolling
            "scrollCollapse": true, // Add this to collapse when less data
            "iDisplayLength": 100,
            "bStateSave": true,  // Sauvegarde l'état (recherche, scroll) dans localStorage
            "bSort": true,
            "bInfo": true,
            "bJQueryUI": true,
            "bRetrieve": false,
            "bAutoWidth": false,
            "sPaginationType": "full_numbers",
            "search": {
                "caseInsensitive": true
            },
            "oLanguage": olanguage,
            "fnDrawCallback": highlightSearchCallback
        });


        $('.fixed_datatable').dataTable({
            "bFilter": false,
            "bPaginate": false,
            "bStateSave": false,
            "bSort": false,
            "bInfo": false,
            "bAutoWidth": false,
            "bJQueryUI": false,
            "fnDrawCallback": function() { gvvSyncWideTableLayout(this); }
        });

        $('.searchable_nosort_datatable').dataTable({
            "bFilter": true,
            "bPaginate": true,
            "iDisplayLength": 100,
            "bStateSave": true,  // Sauvegarde l'état (pagination, recherche) dans localStorage
            "bSort": false,
            "bInfo": true,
            "bAutoWidth": false,
            "bJQueryUI": true,
            "ordering": false,
            "sPaginationType": "full_numbers",
            "search": {
                "caseInsensitive": true
            },
            "oLanguage": olanguage,
            "aLengthMenu": [
                [10, 25, 50, 100, 500, 1000, -1],
                [10, 25, 50, 100, 500, 1000, "Tous les"]
            ],
            "columnDefs": [{
                "orderable": false,
                "targets": "_all"
            }],
            "fnDrawCallback": highlightSearchCallback
        });

        // DataTable pour balance hiérarchique: recherche SANS pagination
        $('.balance_searchable_datatable').dataTable({
            "bFilter": true,
            "bPaginate": false,  // PAS de pagination
            "bStateSave": true,  // Sauvegarde l'état (recherche) dans localStorage
            "bSort": false,
            "bInfo": false,      // Pas d'info "Affichage de 1 à 100 sur 200"
            "bAutoWidth": false,
            "bJQueryUI": true,
            "ordering": false,
            "search": {
                "caseInsensitive": true
            },
            "oLanguage": olanguage,
            "columnDefs": [{
                "orderable": false,
                "targets": "_all"
            }],
            "fnDrawCallback": highlightSearchCallback
        });

        // to replace the select by an input that select values in the dropdown
        $('.big_select').select2({
            placeholder: 'Filtre...',
            width: '300px',
            allowClear: true
        });

        // When the user clicks × on the compte selector, Select2 fires `select2:clearing`
        // BEFORE firing `change` (with the stale old value). We set a flag here so that
        // compte_selection() can detect the clear and navigate to the grand journal page
        // instead of reading the outdated native selectedIndex value.
        $(document).on('select2:clearing', '#selector', function () {
            window._s2_compte_clearing = true;
        });

        // to replace the select by an input that select values in the dropdown
        $('.big_select_large').select2({
            placeholder: 'Filtre...',
            width: '100%',
            allowClear: false
        });

    });

                $('.datatable_500').closest('.dataTables_wrapper').css({
                'max-height': '500px',
                'overflow-y': 'auto'
            });

    // Vignettes PDF manquantes : chaque élément .pdf-needs-thumbnail porte la
    // route de sa vignette (data-thumb-url), qui la génère à la demande. Elles
    // sont chargées une à une pour ne pas lancer toutes les générations à la fois.
    // Appelable au chargement ou sur un contenu injecté ($container, ou null).
    function triggerPdfThumbnails($container) {
        var pdfElements = $container
            ? $container.find('.pdf-needs-thumbnail')
            : $('.pdf-needs-thumbnail');
        if (pdfElements.length === 0) return;

        var processQueue = [];
        pdfElements.each(function() { processQueue.push($(this)); });

        function processNextPdf() {
            if (processQueue.length === 0) return;

            var $element = processQueue.shift();
            var thumbUrl = $element.data('thumb-url');
            if (!thumbUrl) { processNextPdf(); return; }

            var img = new Image();
            img.onload = function() {
                var $img = $('<img class="doc-thumbnail"/>').attr('src', img.src)
                    .attr('title', $element.find('i').attr('title') || '');
                $element.replaceWith($img);
                setTimeout(processNextPdf, 100);
            };
            img.onerror = function() {
                // Pas de vignette possible : l'icône reste affichée
                $element.removeClass('pdf-needs-thumbnail');
                setTimeout(processNextPdf, 100);
            };
            img.src = thumbUrl;
        }

        setTimeout(processNextPdf, 200);
    }

    // Process elements already in the page at load time
    $(document).ready(function() { triggerPdfThumbnails(null); });
    //
    -->
</script>

</body>

</html>