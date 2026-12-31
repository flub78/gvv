/**
 * Éditeur des grilles tarifaires (views/grilles_tarifaires/bs_editeur.php).
 *
 * Les lignes sont tenues en mémoire, dessinées par onglet et envoyées en
 * JSON. Le serveur les contrôle à chaque modification : les règles de
 * validation ne sont écrites qu'une fois, en PHP.
 */
(function () {
    'use strict';

    var d = JSON.parse(document.getElementById('grilles-donnees').textContent);
    var t = d.textes;
    var form = document.getElementById('grilles-form');
    var onglets = document.getElementById('grilles-onglets');
    var feuille = document.getElementById('grilles-feuille');
    var zone = document.getElementById('grilles-controle');
    var activer = document.getElementById('grilles-activer');
    var courante = 'heures';
    // Critères affichés à la demande, par grille
    var ajoutes = {};
    var lignes = d.lignes.map(function (l) {
        // PHP écrit un tableau de critères vide comme une liste
        l.criteres = Object.assign({}, l.criteres);
        l.quantite_parametre = String(parseFloat(l.quantite_parametre));
        l.ignorer_prix_nul = Number(l.ignorer_prix_nul);
        return l;
    });
    var erreurs = [];
    var avertissements = [];
    var modifie = d.saisieRefusee;
    var numero = 0;
    var attente;

    function el(nom, attributs, contenu) {
        var e = document.createElement(nom);
        Object.keys(attributs || {}).forEach(function (a) {
            if (a === 'class') {
                e.className = attributs[a];
            } else if (a in e && typeof attributs[a] !== 'string') {
                e[a] = attributs[a];
            } else {
                e.setAttribute(a, attributs[a]);
            }
        });
        [].concat(contenu === undefined ? [] : contenu).forEach(function (c) {
            e.appendChild(typeof c === 'string'
                ? document.createTextNode(c) : c);
        });
        return e;
    }

    function deLaGrille(cle) {
        return lignes.filter(function (l) { return l.composante === cle; });
    }

    function laGrille(cle) {
        return d.grilles.filter(function (g) { return g.cle === cle; })[0];
    }

    function change(redessiner) {
        modifie = true;
        if (redessiner) {
            dessiner();
        }
        if (activer) {
            activer.disabled = true;
        }
        clearTimeout(attente);
        attente = setTimeout(controler, 400);
    }

    /** @param nom lu par un lecteur d'écran, si la liste n'a pas de <label> */
    function choix(options, valeur, champ, vide, onchange, nom) {
        var connu = options.some(function (o) { return o[0] === valeur; });
        var liste = vide === null ? options : [['', vide]].concat(options);
        if (valeur && !connu) {
            // Produit supprimé depuis : visible, et refusé au contrôle
            liste = liste.concat([[valeur, valeur + ' ?']]);
        }
        var s = el('select', {'class': 'form-select form-select-sm w-auto',
            style: 'max-width: 13rem',
            'data-champ': champ, disabled: !d.modifiable},
            liste.map(function (o) {
                return el('option', {value: o[0], selected: o[0] === valeur},
                    o[1]);
            }));
        if (nom) {
            s.setAttribute('aria-label', nom);
        }
        s.addEventListener('change', function () { onchange(s.value); });
        return s;
    }

    /** Critère à plusieurs valeurs : aucune cochée = toutes acceptées */
    function multiple(ligne, critere, options, nom) {
        var valeurs = (ligne.criteres[critere] || []).map(String);
        var liste = options.concat(valeurs.filter(function (v) {
            return !options.some(function (o) { return o[0] === v; });
        }).map(function (v) { return [v, v + ' ?']; }));
        var resume = el('summary', {}, '');
        function resumer() {
            var noms = liste.filter(function (o) {
                return valeurs.indexOf(o[0]) >= 0;
            }).map(function (o) { return o[1]; });
            resume.textContent = noms.length ? noms.join(', ') : t.tous;
            resume.setAttribute('aria-label',
                nom + ' : ' + resume.textContent);
        }
        resumer();
        return el('details', {'data-champ': critere}, [resume].concat(
            filtrable(liste.map(function (o) {
                var c = el('input', {type: 'checkbox', value: o[0],
                    'class': 'form-check-input me-1',
                    checked: valeurs.indexOf(o[0]) >= 0,
                    disabled: !d.modifiable});
                c.addEventListener('change', function () {
                    valeurs = valeurs.filter(function (v) {
                        return v !== o[0];
                    });
                    if (c.checked) {
                        valeurs.push(o[0]);
                    }
                    if (valeurs.length) {
                        ligne.criteres[critere] = valeurs;
                    } else {
                        delete ligne.criteres[critere];
                    }
                    resumer();
                    change(false);
                });
                return el('label', {'class': 'd-block text-nowrap'},
                    [c, o[1]]);
            }))));
    }

    /** Une longue liste défile et se filtre */
    function filtrable(choix) {
        if (choix.length <= 15) {
            return choix;
        }
        var filtre = el('input', {type: 'search', placeholder: t.filtrer,
            'aria-label': t.filtrer,
            'class': 'form-control form-control-sm mb-1'});
        filtre.addEventListener('input', function () {
            var texte = filtre.value.toLowerCase();
            choix.forEach(function (c) {
                c.classList.toggle('d-none',
                    c.textContent.toLowerCase().indexOf(texte) < 0);
                c.classList.toggle('d-block',
                    !c.classList.contains('d-none'));
            });
        });
        return [filtre, el('div', {style:
            'max-height: 15rem; overflow-y: auto'}, choix)];
    }

    function ouiNon(ligne, critere, nom) {
        var v = ligne.criteres[critere] || [];
        return choix([['1', t.oui], ['0', t.non]],
            v.length === 1 ? String(v[0]) : '', critere, t.tous,
            function (valeur) {
                if (valeur === '') {
                    delete ligne.criteres[critere];
                } else {
                    ligne.criteres[critere] = [valeur];
                }
                change(false);
            }, nom);
    }

    /** Intervalles « min-max » ; une borne vide est sans limite */
    function hauteur(ligne, titre) {
        var valeurs = (ligne.criteres.hauteur || ['']).slice();
        return el('div', {}, valeurs.map(function (valeur, i) {
            var bornes = String(valeur).split('-');
            return el('div', {'class': 'd-flex gap-1 align-items-center'},
                [0, 1].map(function (n) {
                    var nom = n ? t.hauteur_max : t.hauteur_min;
                    var saisie = el('input', {type: 'number', min: '0',
                        max: '99999', 'class':
                        'form-control form-control-sm', style: 'width: 5rem',
                        'data-champ': n ? 'hauteur_max' : 'hauteur_min',
                        'aria-label': titre + ', ' + nom,
                        disabled: !d.modifiable});
                    saisie.value = bornes[n] || '';
                    saisie.addEventListener('input', function () {
                        bornes[n] = saisie.value;
                        valeurs[i] = (bornes[0] || '') + '-'
                            + (bornes[1] || '');
                        var gardees = valeurs.filter(function (v) {
                            return v !== '' && v !== '-';
                        });
                        if (gardees.length) {
                            ligne.criteres.hauteur = gardees;
                        } else {
                            delete ligne.criteres.hauteur;
                        }
                        change(false);
                    });
                    return el('label', {'class':
                        'd-flex gap-1 align-items-center'}, [nom, saisie]);
                }));
        }));
    }

    function critere(ligne, c) {
        if (c.choix) {
            return multiple(ligne, c.cle, c.choix, c.nom);
        }
        return c.cle === 'hauteur' ? hauteur(ligne, c.nom)
            : ouiNon(ligne, c.cle, c.nom);
    }

    /** Critères habituels de la grille, utilisés, ou ajoutés à la main */
    function criteresAffiches(grille) {
        var utiles = grille.criteres.concat(ajoutes[grille.cle] || []);
        deLaGrille(grille.cle).forEach(function (l) {
            utiles = utiles.concat(Object.keys(l.criteres));
        });
        return d.criteres.filter(function (c) {
            return utiles.indexOf(c.cle) >= 0;
        });
    }

    function champ(ligne, nom, attributs) {
        var i = el('input', Object.assign({type: 'text', 'data-champ': nom,
            'class': 'form-control form-control-sm',
            disabled: !d.modifiable}, attributs));
        i.value = ligne[nom] === null || ligne[nom] === undefined
            ? '' : ligne[nom];
        i.addEventListener('input', function () {
            ligne[nom] = i.value;
            change(false);
        });
        return i;
    }

    function bouton(icone, texte, classe, action) {
        var b = el('button', {type: 'button', title: texte,
            'aria-label': texte, 'class': 'btn btn-sm ' + classe},
            el('i', {'class': 'fas ' + icone}));
        b.addEventListener('click', action);
        return b;
    }

    function deplacer(ligne, sens) {
        var voisines = deLaGrille(ligne.composante);
        var autre = voisines[voisines.indexOf(ligne) + sens];
        if (autre) {
            var a = lignes.indexOf(ligne), b = lignes.indexOf(autre);
            lignes[a] = autre;
            lignes[b] = ligne;
            change(true);
        }
    }

    /** Tickets donnés au treuillard ou au remorqueur du vol */
    function credit(ligne) {
        return [
            el('td', {}, choix(d.noms_tickets,
                ligne.ticket_type === null ? '' : String(ligne.ticket_type),
                'ticket_type', t.choisir, function (v) {
                    ligne.ticket_type = v;
                    change(false);
                }, t.col_ticket)),
            el('td', {}, champ(ligne, 'quantite_parametre', {inputmode:
                'decimal', maxLength: 9, 'aria-label': t.col_quantite,
                style: 'width: 5rem'})),
            el('td', {}, champ(ligne, 'libelle', {maxLength: d.max_libelle,
                'aria-label': t.col_libelle, style: 'min-width: 14rem'}))
        ];
    }

    /** Réglages propres à la quantité choisie */
    function reglages(ligne) {
        var utiles = [];
        if (ligne.quantite_fonction === 'tranches') {
            utiles = [['quantite_seuil', t.seuil], ['quantite_pas', t.pas]];
        } else if (d.tickets && ligne.quantite_fonction.indexOf('duree')
            === 0) {
            utiles = [['quantite_seuil', t.franchise]];
            if (ligne.composante === 'heures') {
                utiles.push(['quantite_quota', t.quota]);
            }
        }
        return utiles.map(function (c) {
            return el('label', {'class': 'form-text d-flex gap-1 mt-1'
                + ' align-items-center justify-content-between'}, [c[1],
                champ(ligne, c[0], {inputmode: 'numeric', maxLength: 5,
                    style: 'width: 5rem'})]);
        });
    }

    function facturation(ligne, grille) {
        if (grille.cle === 'credits') {
            return credit(ligne);
        }
        if (grille.sources.length === 1) {
            return [];
        }
        var regler = function (nom, redessiner) {
            return function (v) { ligne[nom] = v; change(redessiner); };
        };
        var produit = [choix(grille.sources, ligne.produit_source,
            'produit_source', null, regler('produit_source', true),
            t.col_source)];
        if (ligne.produit_source === 'aucun') {
            return [el('td', {colSpan: 4}, produit)];
        }
        if (ligne.produit_source === 'produit') {
            produit.push(choix(d.produits, ligne.produit || '', 'produit',
                t.choisir, regler('produit', false), t.col_produit));
        }
        // Au planeur, un produit nommé peut aussi avoir un remplaçant
        if (ligne.produit_source !== 'produit' || d.tickets) {
            produit.push(el('label', {'class': 'form-text d-block'},
                [ligne.produit_source === 'produit' ? t.col_remplacant
                    : t.col_defaut, choix(d.produits, ligne.produit_defaut || '',
                    'produit_defaut', t.aucun_defaut,
                    regler('produit_defaut', false))]));
        }
        var nul = el('input', {type: 'checkbox', 'data-champ':
            'ignorer_prix_nul', 'class': 'form-check-input me-1',
            checked: ligne.ignorer_prix_nul === 1, disabled: !d.modifiable});
        nul.addEventListener('change', function () {
            ligne.ignorer_prix_nul = nul.checked ? 1 : 0;
            change(false);
        });
        return [
            el('td', {}, produit),
            el('td', {}, [el('div', {'class': 'd-flex gap-1'}, [
                choix(d.quantites, ligne.quantite_fonction,
                    'quantite_fonction', null,
                    regler('quantite_fonction', true), t.col_calcul),
                champ(ligne, 'quantite_parametre', {inputmode: 'decimal',
                    size: 5, maxLength: 9, 'aria-label': t.col_quantite,
                    style: 'width: 5rem'})])].concat(reglages(ligne))),
            el('td', {}, champ(ligne, 'libelle', {maxLength: d.max_libelle,
                'aria-label': t.col_libelle, style: 'min-width: 14rem'})),
            el('td', {}, [
                choix(d.facture_a, ligne.facture_a, 'facture_a', null,
                    regler('facture_a', false), t.col_facture_a)
            ].concat(paiement(ligne), [
                el('label', {'class': 'form-text d-block'},
                    [nul, t.col_prix_nul])]))
        ];
    }

    function paiement(ligne) {
        if (!d.tickets) {
            return [];
        }
        return [el('label', {'class': 'form-text d-block'}, [t.col_paiement,
            choix(d.tickets, ligne.paiement === 'ticket'
                ? String(ligne.ticket_type) : '', 'paiement', t.au_tarif,
                function (v) {
                    ligne.paiement = v ? 'ticket' : 'tarif';
                    ligne.ticket_type = v || null;
                    change(false);
                })])];
    }

    function dessinerLigne(ligne, rang, grille) {
        var tr = el('tr', {'data-rang': String(rang)}, [
            el('td', {}, String(rang))
        ].concat(criteresAffiches(grille).map(function (c) {
            return el('td', {}, critere(ligne, c));
        }), facturation(ligne, grille)));
        if (d.modifiable) {
            tr.appendChild(el('td', {'class': 'text-nowrap'}, [
                bouton('fa-arrow-up', t.monter, 'btn-outline-secondary',
                    function () { deplacer(ligne, -1); }),
                bouton('fa-arrow-down', t.descendre, 'btn-outline-secondary',
                    function () { deplacer(ligne, 1); }),
                bouton('fa-trash', t.retirer, 'btn-outline-danger',
                    function () {
                        lignes.splice(lignes.indexOf(ligne), 1);
                        change(true);
                    })
            ]));
        }
        return tr;
    }

    function ajouter(composante, criteres) {
        var grille = laGrille(composante);
        lignes.push({composante: composante, criteres: criteres || {},
            produit_source: grille.nouvelle[0], produit: '',
            produit_defaut: '', quantite_fonction: grille.nouvelle[1],
            quantite_parametre: '1', quantite_seuil: null,
            quantite_pas: null, quantite_quota: null, libelle: grille.nouvelle[2],
            facture_a: 'payeur', paiement: 'tarif', ticket_type: null,
            ignorer_prix_nul: 0});
        if (grille.premiere && criteres) {
            // Un cas particulier passe avant les lignes générales
            var premiere = lignes.indexOf(deLaGrille(composante)[0]);
            lignes.splice(premiere, 0, lignes.pop());
        }
        courante = composante;
        change(true);
    }

    function dessiner() {
        onglets.replaceChildren.apply(onglets, d.grilles.map(function (g) {
            var a = el('button', {type: 'button', 'data-grille': g.cle,
                'class': 'nav-link' + (g.cle === courante ? ' active' : '')},
                [g.nom + ' ', el('span', {'class': 'badge bg-secondary'},
                    String(deLaGrille(g.cle).length))]);
            a.addEventListener('click', function () {
                courante = g.cle;
                dessiner();
                signaler();
            });
            return el('li', {'class': 'nav-item'}, a);
        }));

        var grille = laGrille(courante);
        var affiches = criteresAffiches(grille);
        var colonnes = affiches.map(function (c) { return c.nom; });
        if (grille.cle === 'credits') {
            colonnes = colonnes.concat([t.col_ticket, t.col_quantite,
                t.col_libelle]);
        } else if (grille.sources.length > 1) {
            colonnes = colonnes.concat([t.col_produit, t.col_quantite,
                t.col_libelle, t.col_facture_a]);
        }
        var contenu = deLaGrille(courante);
        var table = el('table', {'class':
            'table table-sm table-striped align-middle',
            'data-table': courante}, [
            el('thead', {}, el('tr', {}, [el('th', {}, '#')].concat(
                colonnes.map(function (c) {
                    return el('th', {}, c);
                }), d.modifiable ? [el('th', {})] : []))),
            el('tbody', {}, contenu.map(function (l, i) {
                return dessinerLigne(l, i + 1, grille);
            }))
        ]);
        feuille.replaceChildren(el('p', {'class': 'text-muted'}, grille.aide),
            contenu.length ? el('div', {'class': 'table-responsive'}, table)
                : el('p', {}, t.vide));
        if (d.modifiable) {
            var plus = el('button', {type: 'button', id: 'grilles-ajouter',
                'class': 'btn btn-outline-primary btn-sm'}, t.ajouter);
            plus.addEventListener('click', function () {
                ajouter(courante);
            });
            var caches = d.criteres.filter(function (c) {
                return affiches.indexOf(c) < 0;
            });
            feuille.appendChild(el('div', {'class': 'd-flex gap-2'},
                [plus].concat(caches.length && contenu.length
                    ? [ajoutCritere(caches)] : [])));
        }
    }

    /** Liste qui ajoute une colonne à la grille affichée */
    function ajoutCritere(caches) {
        var s = choix(caches.map(function (c) { return [c.cle, c.nom]; }),
            '', 'critere', t.critere_ajouter, function (v) {
                ajoutes[courante] = (ajoutes[courante] || []).concat(v);
                dessiner();
                signaler();
            });
        s.id = 'grilles-critere';
        s.setAttribute('aria-label', t.critere_ajouter);
        return s;
    }

    /** Montre les erreurs du dernier contrôle, par onglet et par ligne */
    function signaler() {
        onglets.querySelectorAll('[data-grille]').forEach(function (a) {
            var fautif = erreurs.some(function (e) {
                return e.composante === a.dataset.grille;
            });
            var badge = a.querySelector('.badge');
            badge.classList.toggle('bg-danger', fautif);
            badge.classList.toggle('bg-secondary', !fautif);
        });
        feuille.querySelectorAll('tr[data-rang]').forEach(function (tr) {
            tr.classList.toggle('table-danger', erreurs.some(function (e) {
                return e.composante === courante
                    && String(e.rang) === tr.dataset.rang;
            }));
        });
    }

    function afficherErreurs() {
        if (!erreurs.length) {
            zone.replaceChildren(el('div', {'class': 'alert alert-success',
                id: 'grilles-valide'}, t.valide));
            avertir();
            return;
        }
        zone.replaceChildren(el('div', {'class': 'alert alert-warning',
            id: 'grilles-erreurs'}, el('ul', {'class': 'mb-0'},
            erreurs.map(function (e) {
                var li = el('li', {}, e.message + ' ');
                if (e.criteres && d.modifiable) {
                    var b = el('button', {type: 'button', 'class':
                        'btn btn-sm btn-warning grilles-cas'}, t.cas_ajouter);
                    b.addEventListener('click', function () {
                        ajouter(e.composante, Object.assign({}, e.criteres));
                    });
                    li.appendChild(b);
                }
                return li;
            }))));
        avertir();
    }

    /** N'empêche pas d'activer */
    function avertir() {
        if (avertissements.length) {
            zone.appendChild(el('div', {'class': 'alert alert-warning',
                id: 'grilles-avertissements'}, el('ul', {'class': 'mb-0'},
                avertissements.map(function (a) {
                    return el('li', {}, a);
                }))));
        }
    }

    /** Saisie que le serveur ne peut pas lire : l'enregistrer la perdrait */
    function bloquer(bloque) {
        var enregistrer = document.getElementById('grilles-enregistrer');
        if (enregistrer) {
            enregistrer.disabled = bloque;
        }
    }

    function refus(message) {
        zone.replaceChildren(el('div', {'class': 'alert alert-danger',
            id: 'grilles-erreurs'}, message));
    }

    function controler() {
        var n = ++numero;
        preparer();
        var envoi = new FormData(form);
        // Un formulaire en lecture seule n'envoie pas ses champs
        envoi.set('date_effet', document.getElementById('grilles-date').value);
        fetch(d.controle, {method: 'POST', body: envoi}).then(function (r) {
            return r.json();
        }).then(function (r) {
            if (n !== numero) {
                return; // une saisie plus récente est en cours de contrôle
            }
            if (r.refus) {
                refus(r.refus);
                bloquer(true);
                return;
            }
            bloquer(false);
            erreurs = r.erreurs;
            avertissements = r.avertissements;
            signaler();
            afficherErreurs();
            if (activer) {
                activer.disabled = erreurs.length > 0;
            }
        }).catch(function () {
            if (n === numero) {
                refus(t.controle_impossible);
            }
        });
    }

    function preparer() {
        document.getElementById('grilles-lignes').value =
            JSON.stringify(lignes);
    }

    // Sur le document : la confirmation (bs_confirmation.php) est passée avant
    document.addEventListener('submit', function (e) {
        if (e.target === form && !e.defaultPrevented) {
            preparer();
            modifie = false;
        }
    });
    ['grilles-date', 'grilles-commentaire'].forEach(function (id) {
        document.getElementById(id).addEventListener('input', function () {
            change(false);
        });
    });
    window.addEventListener('beforeunload', function (e) {
        if (modifie) {
            e.preventDefault();
        }
    });

    dessiner();
    controler();
}());
