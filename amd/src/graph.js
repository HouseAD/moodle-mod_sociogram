// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Network graph and target diagram for mod_sociogram (plain SVG, no libraries).
 *
 * @module     mod_sociogram/graph
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    var NS = 'http://www.w3.org/2000/svg';
    var COLORS = {
        popular: '#2e7d32', rejected: '#c62828', neglected: '#f9a825',
        controversial: '#0288d1', average: '#78909c', unknown: '#78909c'
    };

    var el = function(name, attrs, parent) {
        var e = document.createElementNS(NS, name);
        Object.keys(attrs || {}).forEach(function(k) {
            e.setAttribute(k, attrs[k]);
        });
        if (parent) {
            parent.appendChild(e);
        }
        return e;
    };

    /**
     * Simple force-directed layout. Positive edges attract, everybody repels.
     *
     * @param {Array} nodes
     * @param {Array} links
     * @param {Number} w
     * @param {Number} h
     */
    var layout = function(nodes, links, w, h) {
        // Fruchterman-Reingold in a unit area, then scaled to fit the drawing.
        var n = nodes.length;
        if (!n) {
            return;
        }
        nodes.forEach(function(nd, i) {
            var a = 2 * Math.PI * i / n;
            nd.x = Math.cos(a) + (Math.random() - 0.5) * 0.1;
            nd.y = Math.sin(a) + (Math.random() - 0.5) * 0.1;
        });
        var k = Math.sqrt(4 / n);
        var degree = nodes.map(function(nd) {
            return links.filter(function(l) {
                return l.s === nd || l.t === nd;
            }).length;
        });
        var temp = 0.3;
        for (var it = 0; it < 500; it++) {
            nodes.forEach(function(nd) {
                nd.dx = 0;
                nd.dy = 0;
            });
            for (var i = 0; i < n; i++) {
                for (var j = i + 1; j < n; j++) {
                    var a1 = nodes[i], b1 = nodes[j];
                    var dx = a1.x - b1.x, dy = a1.y - b1.y;
                    var d = Math.sqrt(dx * dx + dy * dy) + 0.001;
                    var f = 2.5 * k * k / d;
                    a1.dx += dx / d * f;
                    a1.dy += dy / d * f;
                    b1.dx -= dx / d * f;
                    b1.dy -= dy / d * f;
                }
            }
            links.forEach(function(l) {
                var dx2 = l.s.x - l.t.x, dy2 = l.s.y - l.t.y;
                var d2 = Math.sqrt(dx2 * dx2 + dy2 * dy2) + 0.001;
                var f2 = d2 * d2 / k * l.strength;
                l.s.dx -= dx2 / d2 * f2;
                l.s.dy -= dy2 / d2 * f2;
                l.t.dx += dx2 / d2 * f2;
                l.t.dy += dy2 / d2 * f2;
            });
            for (var ni = 0; ni < n; ni++) {
                var nd = nodes[ni];
                // Gentle gravity keeps loose students in view; stronger for students without links.
                var g = degree[ni] ? 0.15 : 1.2;
                nd.dx -= nd.x * g * k;
                nd.dy -= nd.y * g * k;
                var disp = Math.sqrt(nd.dx * nd.dx + nd.dy * nd.dy) + 0.0001;
                var step = Math.min(disp, temp);
                nd.x += nd.dx / disp * step;
                nd.y += nd.dy / disp * step;
            }
            temp = Math.max(0.005, temp * 0.985);
        }
        // Students without links stay just outside the others, so they do not squeeze the drawing.
        var linked = nodes.filter(function(nd, i) {
            return degree[i] > 0;
        });
        if (linked.length > 1) {
            var mx0 = 0;
            var my0 = 0;
            linked.forEach(function(nd) {
                mx0 += nd.x / linked.length;
                my0 += nd.y / linked.length;
            });
            var maxr = 0;
            linked.forEach(function(nd) {
                maxr = Math.max(maxr, Math.sqrt((nd.x - mx0) * (nd.x - mx0) + (nd.y - my0) * (nd.y - my0)));
            });
            nodes.forEach(function(nd, i) {
                var r0 = Math.sqrt((nd.x - mx0) * (nd.x - mx0) + (nd.y - my0) * (nd.y - my0));
                if (!degree[i] && r0 > maxr * 1.1 && r0 > 0) {
                    nd.x = mx0 + (nd.x - mx0) / r0 * maxr * 1.1;
                    nd.y = my0 + (nd.y - my0) / r0 * maxr * 1.1;
                }
            });
        }
        var minx = Infinity, maxx = -Infinity, miny = Infinity, maxy = -Infinity;
        nodes.forEach(function(nd) {
            minx = Math.min(minx, nd.x);
            maxx = Math.max(maxx, nd.x);
            miny = Math.min(miny, nd.y);
            maxy = Math.max(maxy, nd.y);
        });
        var mx = 60, my = 40;
        var sx = (w - 2 * mx) / Math.max(maxx - minx, 0.001);
        var sy = (h - 2 * my) / Math.max(maxy - miny, 0.001);
        nodes.forEach(function(nd) {
            nd.x = mx + (nd.x - minx) * sx;
            nd.y = my + (nd.y - miny) * sy;
        });
        // Push overlapping circles (and their labels) apart.
        for (var pass = 0; pass < 80; pass++) {
            var moved = false;
            for (var p = 0; p < n; p++) {
                for (var q = p + 1; q < n; q++) {
                    var A = nodes[p], B = nodes[q];
                    var ddx = B.x - A.x, ddy = B.y - A.y;
                    var dist = Math.sqrt(ddx * ddx + ddy * ddy) || 0.01;
                    var min = 75;
                    if (dist < min) {
                        var push = (min - dist) / 2;
                        A.x -= ddx / dist * push;
                        A.y -= ddy / dist * push;
                        B.x += ddx / dist * push;
                        B.y += ddy / dist * push;
                        moved = true;
                    }
                }
            }
            nodes.forEach(function(nd) {
                nd.x = Math.min(w - mx, Math.max(mx, nd.x));
                nd.y = Math.min(h - my, Math.max(my, nd.y));
            });
            if (!moved) {
                break;
            }
        }
    };

    var Graph = function(root) {
        this.root = root;
        this.mode = root.dataset.mode;
        this.data = JSON.parse(root.dataset.graph);
                this.build();
    };

    Graph.prototype.build = function() {
        var self = this;
        var data = this.data;
        var avail = (this.root.clientWidth || 1150) - 260;
        var w = Math.max(600, Math.min(avail, 1100));
        var h = this.mode === 'target' ? w : Math.round(w * 0.7);
        this.w = w;
        this.h = h;
        var byid = {};
        this.nodes = data.students.map(function(s) {
            var nd = {id: s.id, name: s.name, status: s.status, pos: s.pos, neg: s.neg};
            byid[s.id] = nd;
            return nd;
        });
        var posset = {};
        data.pos.forEach(function(e) {
            posset[e[0] + '-' + e[1]] = true;
        });
        var negset = {};
        data.neg.forEach(function(e) {
            negset[e[0] + '-' + e[1]] = true;
        });
        this.links = [];
        data.pos.forEach(function(e) {
            if (byid[e[0]] && byid[e[1]]) {
                self.links.push({s: byid[e[0]], t: byid[e[1]], type: 'pos',
                    mutual: !!posset[e[1] + '-' + e[0]], strength: posset[e[1] + '-' + e[0]] ? 1.5 : 1});
            }
        });
        data.neg.forEach(function(e) {
            if (byid[e[0]] && byid[e[1]]) {
                self.links.push({s: byid[e[0]], t: byid[e[1]], type: 'neg',
                    mutual: !!negset[e[1] + '-' + e[0]], strength: 0});
            }
        });
        layout(this.nodes, this.links.filter(function(l) {
            return l.type === 'pos';
        }), w, h);

        if (this.mode === 'target') {
            this.targetPositions();
        }

        // Layout: a legend panel on the left that stays in view, the drawing on the right.
        this.root.classList.add('sociogram-graph-layout');
        var panel = document.createElement('aside');
        panel.className = 'sociogram-legendpanel small';
        this.panel = panel;
        var wrap = document.createElement('div');
        wrap.className = 'sociogram-graphwrap';
        this.root.appendChild(panel);
        this.root.appendChild(wrap);
        this.view = 'pos';
        this.focus = null;
        this.buildPanel();

        this.svg = el('svg', {viewBox: '0 0 ' + w + ' ' + h, width: '100%', 'class': 'sociogram-svg',
            role: 'img', 'aria-label': data.strings.graphlabel}, wrap);
        var defs = el('defs', {}, this.svg);
        [['pos', '#1565c0'], ['neg', '#c62828']].forEach(function(m) {
            var mk = el('marker', {id: 'sg-arrow-' + m[0], viewBox: '0 0 10 10', refX: 10, refY: 5,
                markerWidth: 9, markerHeight: 9, markerUnits: 'userSpaceOnUse', orient: 'auto-start-reverse'}, defs);
            el('path', {d: 'M0,0 L10,5 L0,10 z', fill: m[1]}, mk);
        });
        this.draw();
    };

    /**
     * Sample line for the legend, drawn the same way as in the graph.
     *
     * @param {String} type pos or neg
     * @param {Boolean} mutual
     * @return {String} svg markup
     */
    var sample = function(type, mutual) {
        var col = type === 'pos' ? '#1565c0' : '#c62828';
        var dash = type === 'neg' ? ' stroke-dasharray="6 4"' : '';
        var head = '<path d="M38,1 L46,6 L38,11 z" fill="' + col + '"/>';
        var tail = mutual ? '<path d="M10,1 L2,6 L10,11 z" fill="' + col + '"/>' : '';
        return '<svg width="48" height="12" aria-hidden="true" class="me-2 flex-shrink-0">' +
            '<line x1="' + (mutual ? 9 : 2) + '" y1="6" x2="39" y2="6" stroke="' + col + '" stroke-width="' +
            (mutual ? 3 : 1.5) + '"' + dash + '/>' + tail + head + '</svg>';
    };

    var esc = function(t) {
        var d = document.createElement('div');
        d.textContent = t;
        return d.innerHTML;
    };

    Graph.prototype.buildPanel = function() {
        var self = this;
        var data = this.data;
        var str = data.strings;
        var html = '';
        if (data.neg.length) {
            html += '<fieldset class="mb-3"><legend class="fs-6 fw-bold mb-1">' + esc(str.graphview) + '</legend>';
            [['pos', str.graphview_pos], ['both', str.graphview_both], ['neg', str.graphview_neg]].forEach(function(o) {
                html += '<div class="form-check"><input class="form-check-input" type="radio" name="sg-view" ' +
                    'id="sg-view-' + o[0] + '" value="' + o[0] + '"' + (self.view === o[0] ? ' checked' : '') + '>' +
                    '<label class="form-check-label" for="sg-view-' + o[0] + '">' + esc(o[1]) + '</label></div>';
            });
            html += '</fieldset>';
        }
        html += '<div class="fw-bold mb-1">' + esc(str.legend) + '</div>';
        var row = function(icon, text) {
            return '<div class="d-flex align-items-center mb-1">' + icon + '<span>' + esc(text) + '</span></div>';
        };
        if (this.view !== 'neg') {
            html += row(sample('pos', false), str.legend_posone);
            html += row(sample('pos', true), str.legend_posmutual);
        }
        if (this.view !== 'pos') {
            html += row(sample('neg', false), str.legend_negone);
            html += row(sample('neg', true), str.legend_negmutual);
        }
        var num = '<span class="sociogram-legendnum me-2 flex-shrink-0">3</span>';
        html += row(num, this.view === 'neg' ? str.legend_numneg : str.legend_numpos);
        if (this.mode === 'target') {
            html += '<div class="mt-2 mb-1">' + esc(str.legend_rings) + '</div>';
        }
        html += '<div class="fw-bold mt-3 mb-1">' + esc(str.legend_colours) + '</div>';
        Object.keys(data.statusnames).forEach(function(st) {
            if (st === 'unknown') {
                return;
            }
            html += row('<span class="sociogram-legenddot me-2 flex-shrink-0" style="background:' + COLORS[st] +
                '"></span>', data.statusnames[st]);
        });
        html += '<div class="text-muted mt-3">' + esc(str.legend_tip) + '</div>';
        if (this.focus) {
            html += '<button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-action="sg-unfocus">' +
                esc(str.showall) + '</button>';
        }
        this.panel.innerHTML = html;
        this.panel.querySelectorAll('input[name="sg-view"]').forEach(function(r) {
            r.addEventListener('change', function() {
                self.view = r.value;
                self.buildPanel();
                self.draw();
            });
        });
        var unf = this.panel.querySelector('[data-action="sg-unfocus"]');
        if (unf) {
            unf.addEventListener('click', function() {
                self.focus = null;
                self.buildPanel();
                self.draw();
            });
        }
    };

    Graph.prototype.targetPositions = function() {
        var w = this.w, cx = w / 2, cy = w / 2;
        var maxpos = 0;
        this.nodes.forEach(function(n) {
            maxpos = Math.max(maxpos, n.pos);
        });
        var rings = 4;
        this.rings = rings;
        // Angle from the force layout keeps friends close together.
        this.nodes.forEach(function(n) {
            n.angle = Math.atan2(n.y - cy, n.x - cx);
            var level = maxpos > 0 ? Math.round((1 - n.pos / maxpos) * (rings - 1)) : rings - 1;
            n.ring = level;
        });
        var self = this;
        var byangle = function(a, b) {
            return a.angle - b.angle;
        };
        for (var r = 0; r < rings; r++) {
            var inring = [];
            for (var ni = 0; ni < this.nodes.length; ni++) {
                if (this.nodes[ni].ring === r) {
                    inring.push(this.nodes[ni]);
                }
            }
            inring.sort(byangle);
            var radius = (r + 0.6) / (rings + 0.2) * (w / 2 - 50);
            if (r === 0 && inring.length === 1) {
                radius = 0;
            }
            // Keep each student near their own angle, but at least a minimum distance from the next one.
            var mingap = inring.length ? Math.min(2 * Math.PI / inring.length, radius > 0 ? 80 / radius : 0) : 0;
            var angles = inring.map(function(n) {
                return n.angle;
            });
            for (var pass = 0; pass < 60 && inring.length > 1; pass++) {
                for (var i = 0; i < angles.length; i++) {
                    var j = (i + 1) % angles.length;
                    var gap = angles[j] - angles[i];
                    if (j === 0) {
                        gap += 2 * Math.PI;
                    }
                    if (gap < mingap) {
                        var shift = (mingap - gap) / 2;
                        angles[i] -= shift;
                        angles[j] += shift;
                    }
                }
            }
            for (var k = 0; k < inring.length; k++) {
                inring[k].x = cx + Math.cos(angles[k]) * radius;
                inring[k].y = cy + Math.sin(angles[k]) * radius;
            }
        }
        self.cx = cx;
        self.cy = cy;
    };

    Graph.prototype.draw = function() {
        var self = this;
        var svg = this.svg;
        while (svg.childNodes.length > 1) {
            svg.removeChild(svg.lastChild);
        }
        if (this.mode === 'target') {
            for (var r = this.rings - 1; r >= 0; r--) {
                el('circle', {cx: this.cx, cy: this.cy, r: (r + 1.1) / (this.rings + 0.2) * (this.w / 2 - 50),
                    fill: r % 2 ? '#f5f7fa' : '#eceff4', stroke: '#cfd8dc'}, svg);
            }
        }
        var linkgroup = el('g', {}, svg);
        var nodegroup = el('g', {}, svg);
        var R = 20;
        var involved = {};
        if (this.focus) {
            involved[this.focus] = true;
            this.links.forEach(function(l) {
                if (l.s.id === self.focus || l.t.id === self.focus) {
                    involved[l.s.id] = involved[l.t.id] = true;
                }
            });
        }
        var drawlinks = function() {
            while (linkgroup.firstChild) {
                linkgroup.removeChild(linkgroup.firstChild);
            }
            self.links.forEach(function(l) {
                if ((l.type === 'neg' && self.view === 'pos') || (l.type === 'pos' && self.view === 'neg')) {
                    return;
                }
                if (l.mutual && l.s.id > l.t.id) {
                    return;
                }
                var dx = l.t.x - l.s.x, dy = l.t.y - l.s.y;
                var d = Math.sqrt(dx * dx + dy * dy) || 1;
                var ux = dx / d, uy = dy / d;
                var dim = self.focus && l.s.id !== self.focus && l.t.id !== self.focus;
                var g = el('g', {'class': 'sociogram-link'}, linkgroup);
                var pts = {x1: l.s.x + ux * R, y1: l.s.y + uy * R, x2: l.t.x - ux * (R + 2), y2: l.t.y - uy * (R + 2)};
                var attrs = Object.assign({
                    stroke: l.type === 'pos' ? '#1565c0' : '#c62828',
                    'stroke-width': l.mutual ? 3 : 1.3,
                    'stroke-opacity': dim ? 0.07 : (l.mutual ? 0.9 : (self.focus ? 0.9 : 0.55)),
                    'marker-end': 'url(#sg-arrow-' + l.type + ')'
                }, pts);
                if (l.mutual) {
                    attrs['marker-start'] = 'url(#sg-arrow-' + l.type + ')';
                }
                if (l.type === 'neg') {
                    attrs['stroke-dasharray'] = '6 4';
                }
                if (dim) {
                    attrs['marker-end'] = '';
                    attrs['marker-start'] = '';
                }
                el('line', attrs, g);
                // Wide invisible line so the explanation also appears when pointing near a thin arrow.
                el('line', Object.assign({stroke: 'transparent', 'stroke-width': 10}, pts), g);
                var key = 'arrow_' + l.type + (l.mutual ? 'mutual' : '');
                el('title', {}, g).textContent = self.data.strings[key].replace('{a}', l.s.name).replace('{b}', l.t.name);
            });
        };
        drawlinks();
        this.nodes.forEach(function(n) {
            var g = el('g', {transform: 'translate(' + n.x + ',' + n.y + ')', 'class': 'sociogram-node',
                opacity: self.focus && !involved[n.id] ? 0.3 : 1}, nodegroup);
            el('circle', {r: R, fill: COLORS[n.status] || '#78909c', stroke: '#fff', 'stroke-width': 2}, g);
            var t = el('text', {'text-anchor': 'middle', y: R + 14, 'font-size': 13, fill: '#212529'}, g);
            t.textContent = n.name;
            var c = el('text', {'text-anchor': 'middle', y: 5, 'font-size': 12, fill: '#fff', 'font-weight': 'bold'}, g);
            c.textContent = self.view === 'neg' ? n.neg : n.pos;
            var title = el('title', {}, g);
            title.textContent = n.name + ' (+' + n.pos + (self.data.neg.length ? ' / -' + n.neg : '') + ')';
            // Dragging.
            g.addEventListener('pointerdown', function(ev) {
                ev.preventDefault();
                g.setPointerCapture(ev.pointerId);
                var pt = svg.createSVGPoint();
                var sx = ev.clientX, sy = ev.clientY, dragged = false;
                var move = function(e) {
                    if (Math.abs(e.clientX - sx) + Math.abs(e.clientY - sy) > 4) {
                        dragged = true;
                    }
                    pt.x = e.clientX;
                    pt.y = e.clientY;
                    var p = pt.matrixTransform(svg.getScreenCTM().inverse());
                    n.x = p.x;
                    n.y = p.y;
                    g.setAttribute('transform', 'translate(' + n.x + ',' + n.y + ')');
                    drawlinks();
                };
                var up = function() {
                    g.removeEventListener('pointermove', move);
                    g.removeEventListener('pointerup', up);
                    if (!dragged) {
                        // A click without dragging shows only this student's arrows (click again to show all).
                        self.focus = self.focus === n.id ? null : n.id;
                        self.buildPanel();
                        self.draw();
                    }
                };
                g.addEventListener('pointermove', move);
                g.addEventListener('pointerup', up);
            });
        });
    };

    return {
        /**
         * Init.
         *
         * @param {String} selector
         */
        init: function(selector) {
            var root = document.querySelector(selector);
            if (root) {
                new Graph(root);
            }
        }
    };
});
