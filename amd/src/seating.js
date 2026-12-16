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
 * Seating plan editor and optimiser for mod_sociogram.
 *
 * Works with or without questionnaire answers: without answers only the teacher's own rules are used.
 *
 * @module     mod_sociogram/seating
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core_user/repository'], function(UserRepo) {

    var NEG = ['workneg', 'socialneg', 'otherneg'];

    var GOALPRESETS = {
        work: {work: 8, friends: 2, conflict: 8, isolated: 5, learn: 2, mix: 0},
        learn: {work: 3, friends: 1, conflict: 8, isolated: 4, learn: 9, mix: 0},
        calm: {work: 3, friends: 0, conflict: 10, isolated: 4, learn: 2, mix: 3},
        mix: {work: 2, friends: 0, conflict: 8, isolated: 5, learn: 2, mix: 8}
    };

    var key = function(r, c) {
        return r + ',' + c;
    };

    var h = function(tag, attrs, children) {
        var e = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function(k) {
            if (k === 'text') {
                e.textContent = attrs[k];
            } else if (k === 'class') {
                e.className = attrs[k];
            } else if (k.indexOf('on') === 0) {
                e.addEventListener(k.substring(2), attrs[k]);
            } else {
                e.setAttribute(k, attrs[k]);
            }
        });
        (children || []).forEach(function(c) {
            if (c) {
                e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
            }
        });
        return e;
    };

    var UNARY = ['front', 'back', 'left', 'mid', 'right'];
    var ROWTYPES = ['front', 'back'];
    var COLPOS = ['any', 'left', 'mid', 'right'];
    var ROWPOS = ['any', 'front', 'back'];

    /**
     * Bring a rule (also from older saved plans) into the current shape: a and b are lists of user ids.
     *
     * @param {Object} r
     * @return {Object}
     */
    var normaliseRule = function(r) {
        var list = function(v) {
            if (v === undefined || v === null || v === '') {
                return [];
            }
            return (Array.isArray(v) ? v : [v]).map(function(x) {
                return parseInt(x, 10);
            }).filter(function(x) {
                return x > 0;
            });
        };
        var out = {type: r.type, a: list(r.a)};
        if (UNARY.indexOf(r.type) >= 0) {
            var allowed = ROWTYPES.indexOf(r.type) >= 0 ? COLPOS : ROWPOS;
            out.pos = allowed.indexOf(r.pos) >= 0 ? r.pos : 'any';
        } else {
            out.b = list(r.b);
        }
        return out;
    };

    /**
     * Build preset layouts.
     *
     * @param {String} type
     * @param {Number} n number of seats wanted
     * @return {Object} {rows, cols, seats}
     */
    var preset = function(type, n) {
        var seats = [];
        var rows, cols, i, r, c, perrow;
        n = Math.max(1, n);
        var blocks = function(bw, bh, perrowblocks) {
            // Tables of bw x bh seats, with one empty cell between tables.
            var ntables = Math.ceil(n / (bw * bh));
            var tr = Math.ceil(ntables / perrowblocks);
            for (var t = 0; t < ntables; t++) {
                var br = Math.floor(t / perrowblocks), bc = t % perrowblocks;
                for (var y = 0; y < bh; y++) {
                    for (var x = 0; x < bw; x++) {
                        seats.push(key(br * (bh + 1) + y, bc * (bw + 1) + x));
                    }
                }
            }
            return {rows: tr * (bh + 1) - 1, cols: Math.min(ntables, perrowblocks) * (bw + 1) - 1, seats: seats};
        };
        switch (type) {
            case 'duos':
                // Three pairs per row with two aisles, an empty row between rows (e.g. 30 seats: 9 x 8).
                return blocks(2, 1, 3);
            case 'rows3':
                return blocks(3, 1, Math.ceil(n / 3) > 8 ? 3 : 2);
            case 'threes':
                // Groups of three tables: two in front, one behind.
                var nt = Math.ceil(n / 3);
                var tpr = nt > 9 ? 4 : 3;
                for (var ti = 0; ti < nt; ti++) {
                    var tr3 = Math.floor(ti / tpr);
                    var tc3 = ti % tpr;
                    var offs3 = [[0, 0], [0, 1], [1, 0]];
                    for (var oi = 0; oi < offs3.length; oi++) {
                        seats.push(key(tr3 * 3 + offs3[oi][0], tc3 * 3 + offs3[oi][1]));
                    }
                }
                return {rows: Math.ceil(nt / tpr) * 3 - 1, cols: Math.min(nt, tpr) * 3 - 1, seats: seats};
            case 'fours':
                return blocks(2, 2, Math.ceil(n / 4) > 6 ? 4 : 3);
            case 'sixes':
                return blocks(3, 2, Math.ceil(n / 6) > 4 ? 3 : 2);
            case 'dtd':
                // Rows of a pair, a table of three and a pair, with aisles in between.
                rows = Math.ceil(n / 7);
                var dtdcols = [0, 1, 3, 4, 5, 7, 8];
                for (r = 0; r < rows; r++) {
                    for (var ci = 0; ci < dtdcols.length; ci++) {
                        seats.push(key(r * 2, dtdcols[ci]));
                    }
                }
                return {rows: rows * 2 - 1, cols: 9, seats: seats};
            case 'fives':
                // Tables of 3 + 2 seats.
                var ng = Math.ceil(n / 5);
                var gpr = ng > 9 ? 4 : 3;
                var grows = Math.ceil(ng / gpr);
                for (var gi = 0; gi < ng; gi++) {
                    var gr = Math.floor(gi / gpr);
                    var gc = gi % gpr;
                    var offs5 = [[0, 0], [0, 1], [0, 2], [1, 0], [1, 2]];
                    for (var oj = 0; oj < offs5.length; oj++) {
                        seats.push(key(gr * 3 + offs5[oj][0], gc * 4 + offs5[oj][1]));
                    }
                }
                return {rows: grows * 3 - 1, cols: Math.min(ng, gpr) * 4 - 1, seats: seats};
            case 'singles':
                perrow = Math.ceil(Math.sqrt(n * 1.5));
                rows = Math.ceil(n / perrow);
                for (i = 0; i < perrow * rows; i++) {
                    r = Math.floor(i / perrow);
                    c = i % perrow;
                    seats.push(key(r * 2, c * 2));
                }
                return {rows: rows * 2 - 1, cols: perrow * 2 - 1, seats: seats};
            case 'horseshoe':
                // U shape open to the front (top): left side, back row, right side.
                var side = Math.max(2, Math.round(n / 3.2));
                var back = Math.max(2, n - 2 * side);
                cols = back + 2;
                rows = side + 1;
                for (r = 0; r < side; r++) {
                    seats.push(key(r, 0));
                    seats.push(key(r, cols - 1));
                }
                for (c = 0; c < cols; c++) {
                    seats.push(key(rows - 1, c));
                }
                return {rows: rows, cols: cols, seats: seats};
            default:
                return {rows: 6, cols: 8, seats: []};
        }
    };

    var BOARDS = ['top', 'bottom', 'left', 'right'];

    /**
     * Turn a layout that was made with the board at the top, so that the front faces the chosen board side.
     * Left and right stay as seen by the students who face the board.
     *
     * @param {Object} p {rows, cols, seats}
     * @param {String} board top|bottom|left|right
     * @return {Object}
     */
    var rotate = function(p, board) {
        if (board === 'top' || BOARDS.indexOf(board) < 0) {
            return p;
        }
        var R = p.rows, C = p.cols;
        var seats = p.seats.map(function(k) {
            var q = k.split(',').map(Number), r = q[0], c = q[1];
            if (board === 'bottom') {
                return key(R - 1 - r, C - 1 - c);
            }
            if (board === 'left') {
                return key(C - 1 - c, r);
            }
            return key(c, R - 1 - r);
        });
        return board === 'bottom' ? {rows: R, cols: C, seats: seats} : {rows: C, cols: R, seats: seats};
    };

    /**
     * Depth (distance from the board) and side position (from the students' left) of a cell.
     *
     * @param {Number} r
     * @param {Number} c
     * @param {String} board
     * @return {Array} [depth, side]
     */
    var orient = function(r, c, board) {
        switch (board) {
            case 'bottom':
                return [-r, -c];
            case 'left':
                return [c, -r];
            case 'right':
                return [-c, r];
            default:
                return [r, c];
        }
    };

    var Seating = function(root) {
        this.root = root;
        var data = JSON.parse(root.dataset.seating);
        this.data = data;
        this.S = data.strings;
        this.students = data.students;
        this.byid = {};
        var self = this;
        data.students.forEach(function(s, i) {
            s.idx = i;
            self.byid[s.id] = s;
        });
        var lay = data.layout || {};
        var seat = data.seating || {};
        var gr = data.grouprules || {};
        this.state = {
            rows: 5, cols: 8, seats: [], assign: {}, locked: {}, rules: [],
            weights: Object.assign({}, GOALPRESETS.work),
            roomname: lay.roomname || '', layoutname: lay.name || '',
            board: BOARDS.indexOf(lay.board) >= 0 ? lay.board : 'top'
        };
        this.others = {};
        this.rf = null;
        var v = data.view || {};
        this.view = {
            photos: v.photos !== undefined ? !!parseInt(v.photos, 10) : true,
            size: ['s', 'm', 'l'].indexOf(v.size) >= 0 ? v.size : 'm',
            names: ['first', 'short', 'full'].indexOf(v.names) >= 0 ? v.names : 'short',
            printphotos: v.printphotos !== undefined ? !!parseInt(v.printphotos, 10) : true
        };
        this.state.rules = this.cleanRules(gr.rules || []);
        if (gr.weights && !Array.isArray(gr.weights)) {
            Object.keys(gr.weights).forEach(function(k) {
                self.state.weights[k] = parseInt(gr.weights[k], 10) || 0;
            });
        }
        if (lay.seats && lay.seats.length) {
            this.state.rows = parseInt(lay.rows, 10) || 5;
            this.state.cols = parseInt(lay.cols, 10) || 8;
            this.state.seats = lay.seats.slice();
        } else {
            var p = rotate(preset('duos', this.students.length), this.state.board);
            this.state.rows = p.rows;
            this.state.cols = p.cols;
            this.state.seats = p.seats;
        }
        var loaded = this.loadSeating(seat);
        this.state.assign = loaded.assign;
        this.state.locked = loaded.locked;
        this.mode = 'students';
        this.selected = null;
        this.buildRelations();
        this.render();
    };

    /**
     * Rules of this group, without students who left the group.
     *
     * @param {Array} rules
     * @return {Array}
     */
    Seating.prototype.cleanRules = function(rules) {
        var self = this;
        return (rules || []).map(normaliseRule).map(function(r) {
            r.a = r.a.filter(function(id) {
                return self.byid[id];
            });
            if (r.b) {
                r.b = r.b.filter(function(id) {
                    return self.byid[id];
                });
            }
            return r;
        }).filter(function(r) {
            return r.a.length && (UNARY.indexOf(r.type) >= 0 || r.b.length || r.a.length > 1);
        });
    };

    /**
     * Stored seats of this group in one version.
     *
     * @param {Object} seat {assign, locked}
     * @return {Object}
     */
    Seating.prototype.loadSeating = function(seat) {
        var self = this, assign = {}, locked = {};
        Object.keys((seat && seat.assign) || {}).forEach(function(k) {
            var id = parseInt(seat.assign[k], 10);
            if (self.byid[id]) {
                assign[k] = id;
            }
        });
        ((seat && seat.locked) || []).forEach(function(k) {
            locked[k] = true;
        });
        return {assign: assign, locked: locked};
    };

    /**
     * Calculate the best plan in every other room version this group uses, with the same rules and goals.
     */
    Seating.prototype.optimiseOthers = function() {
        var self = this;
        var keep = {seats: this.state.seats, assign: this.state.assign, locked: this.state.locked, board: this.state.board};
        (this.data.alsoused || []).forEach(function(o) {
            if (!o.seats || !o.seats.length) {
                return;
            }
            var prev = self.loadSeating(self.others[o.id] || o);
            self.state.seats = o.seats.slice();
            self.state.board = BOARDS.indexOf(o.board) >= 0 ? o.board : 'top';
            self.state.assign = Object.assign({}, prev.assign);
            self.state.locked = Object.assign({}, prev.locked);
            self.optimise();
            self.others[o.id] = {assign: self.state.assign, locked: Object.keys(self.state.locked)};
        });
        this.state.seats = keep.seats;
        this.state.assign = keep.assign;
        this.state.locked = keep.locked;
        this.state.board = keep.board;
        this.computeGeometry();
    };

    /**
     * Turn the relation lists into fast lookup matrices.
     */
    Seating.prototype.buildRelations = function() {
        var n = this.students.length;
        var self = this;
        var mk = function() {
            var m = [];
            for (var i = 0; i < n; i++) {
                m.push(new Float32Array(n));
            }
            return m;
        };
        this.rel = {work: mk(), friends: mk(), neg: mk(), learnfrom: mk(), canhelp: mk()};
        var map = {workpos: 'work', socialpos: 'friends', otherpos: 'friends', learnfrom: 'learnfrom', canhelp: 'canhelp'};
        Object.keys(this.data.relations || {}).forEach(function(t) {
            (self.data.relations[t] || []).forEach(function(e) {
                var a = self.byid[e[0]], b = self.byid[e[1]];
                if (!a || !b) {
                    return;
                }
                var target = NEG.indexOf(t) >= 0 ? 'neg' : map[t];
                if (target) {
                    self.rel[target][a.idx][b.idx] = 1;
                }
            });
        });
        // Positive in either direction (for isolated students).
        this.anypos = mk();
        this.isolated = [];
        for (var i = 0; i < n; i++) {
            var rec = 0;
            for (var j = 0; j < n; j++) {
                if (this.rel.work[j][i] || this.rel.friends[j][i]) {
                    rec++;
                }
                if (this.rel.work[i][j] || this.rel.friends[i][j] || this.rel.work[j][i] || this.rel.friends[j][i]) {
                    this.anypos[i][j] = 1;
                }
            }
            this.isolated.push(this.data.hasanswers && rec <= 1);
        }
    };

    /**
     * Pair score between two students (symmetric).
     *
     * @param {Number} a
     * @param {Number} b
     * @return {Number}
     */
    Seating.prototype.pairScore = function(a, b) {
        var w = this.state.weights, R = this.rel, s = 0;
        if (this.data.hasanswers) {
            var work = R.work[a][b] + R.work[b][a];
            s += w.work * (work + (work === 2 ? 1 : 0));
            var fr = R.friends[a][b] + R.friends[b][a];
            s += w.friends * (fr + (fr === 2 ? 1 : 0));
            var neg = R.neg[a][b] + R.neg[b][a];
            s -= w.conflict * neg * 4;
            var l1 = R.learnfrom[a][b] + R.canhelp[b][a];
            var l2 = R.learnfrom[b][a] + R.canhelp[a][b];
            s += w.learn * (l1 + l2 + (l1 === 2 ? 1 : 0) + (l2 === 2 ? 1 : 0));
            if (!work && !fr && !neg && !l1 && !l2) {
                s += w.mix * 0.8;
            } else if (w.mix) {
                s -= w.mix * 0.3 * (work + fr);
            }
        }
        return s;
    };

    /**
     * Precompute neighbour edges for the current room.
     */
    Seating.prototype.computeGeometry = function() {
        var board = this.state.board;
        var seats = this.state.seats.slice();
        var set = {};
        seats.forEach(function(k) {
            set[k] = true;
        });
        var idx = {};
        seats.forEach(function(k, i) {
            idx[k] = i;
        });
        var edges = [];
        var rowsUsed = {};
        seats.forEach(function(k) {
            var p = k.split(',').map(Number);
            rowsUsed[p[0]] = true;
            var r = p[0], c = p[1];
            [[0, 1, 1], [1, 0, 0.6], [1, 1, 0.35], [1, -1, 0.35]].forEach(function(d) {
                var k2 = key(r + d[0], c + d[1]);
                if (!set[k2]) {
                    return;
                }
                if (d[0] === 1 && d[1] !== 0) {
                    // Diagonal only within one table (a connecting seat exists).
                    if (!set[key(r + 1, c)] && !set[key(r, c + d[1])]) {
                        return;
                    }
                }
                edges.push([idx[k], idx[k2], d[2]]);
            });
        });
        // Rows and columns as seen from the board: depth 0 is the front.
        var depth = seats.map(function(k) {
            var p = k.split(',').map(Number);
            return orient(p[0], p[1], board)[0];
        });
        var deplist = depth.filter(function(d, i) {
            return depth.indexOf(d) === i;
        }).sort(function(a, b) {
            return a - b;
        });
        var rowrank = depth.map(function(d) {
            return deplist.indexOf(d);
        });
        rowsUsed = {};
        deplist.forEach(function(d) {
            rowsUsed[d] = true;
        });
        var rowlist = deplist;
        var cols = seats.map(function(k) {
            var p = k.split(',').map(Number);
            return orient(p[0], p[1], board)[1];
        });
        var cmin = cols.length ? Math.min.apply(null, cols) : 0;
        var cmax = cols.length ? Math.max.apply(null, cols) : 0;
        this.geo = {seats: seats, edges: edges, rowrank: rowrank, nrows: rowlist.length,
            col: cols, cmin: cmin, cmax: cmax};
    };

    /**
     * How far a seat is outside the zone a rule asks for (0 = inside).
     *
     * @param {Number} seat seat index
     * @param {String} row any|front|back
     * @param {String} col any|left|mid|right
     * @return {Number}
     */
    Seating.prototype.zoneDistance = function(seat, row, col) {
        var g = this.geo, bad = 0;
        if (row !== 'any') {
            var hr = Math.ceil(g.nrows / 3);
            var rr = g.rowrank[seat];
            bad += row === 'front' ? Math.max(0, rr - (hr - 1)) : Math.max(0, (g.nrows - hr) - rr);
        }
        if (col !== 'any') {
            var span = g.cmax - g.cmin + 1;
            var w = Math.ceil(span / 3);
            var fromleft = g.col[seat] - g.cmin, fromright = g.cmax - g.col[seat];
            if (col === 'left') {
                bad += Math.max(0, fromleft - (w - 1));
            } else if (col === 'right') {
                bad += Math.max(0, fromright - (w - 1));
            } else {
                bad += Math.max(0, w - fromleft, w - fromright);
            }
        }
        return bad;
    };

    /**
     * Readable text of a rule.
     *
     * @param {Object} r
     * @return {String}
     */
    Seating.prototype.ruleText = function(r) {
        var S = this.S, self = this;
        var names = function(list) {
            return list.map(function(id) {
                return self.byid[id] ? self.byid[id].name : '?';
            }).join(', ');
        };
        var txt = names(r.a) + ' — ' + S['rule_' + r.type];
        if (r.pos && r.pos !== 'any') {
            txt += ' (' + S['pos_' + r.pos] + ')';
        }
        if (r.b && r.b.length) {
            txt += ' — ' + names(r.b);
        } else if (r.b) {
            txt += ' (' + S.amongthemselves + ')';
        }
        return txt;
    };

    /**
     * Score of a full assignment (array seat index -> student index or -1).
     *
     * @param {Array} asg
     * @param {Array} P pair matrix
     * @param {Boolean} details collect warnings
     * @return {Object}
     */
    Seating.prototype.evaluate = function(asg, P, details) {
        var g = this.geo, self = this, total = 0, warnings = [];
        var n = this.students.length;
        var goodneighbour = new Array(n).fill(false);
        var hasneighbour = new Array(n).fill(false);
        g.edges.forEach(function(e) {
            var a = asg[e[0]], b = asg[e[1]];
            if (a < 0 || b < 0) {
                return;
            }
            total += e[2] * P[a][b];
            hasneighbour[a] = hasneighbour[b] = true;
            if (self.anypos[a][b]) {
                goodneighbour[a] = goodneighbour[b] = true;
            }
            if (details && e[2] >= 0.6) {
                if (self.data.hasanswers && (self.rel.neg[a][b] || self.rel.neg[b][a])) {
                    warnings.push(self.S.warn_negative.replace('{a}', self.students[a].name)
                        .replace('{b}', self.students[b].name));
                }
            }
        });
        var w = this.state.weights;
        if (this.data.hasanswers && w.isolated) {
            for (var i = 0; i < n; i++) {
                if (this.isolated[i]) {
                    total += goodneighbour[i] ? w.isolated * 3 : -w.isolated * 3;
                }
            }
        }
        // Unary rules.
        var pos = new Array(n).fill(-1);
        asg.forEach(function(s, seat) {
            if (s >= 0) {
                pos[s] = seat;
            }
        });
        this.unary.forEach(function(u) {
            var seat = pos[u.s];
            if (seat < 0) {
                return;
            }
            var bad = self.zoneDistance(seat, u.row, u.col);
            total -= 40 * bad * (bad >= 2 ? 2 : 1);
            if (details && bad > 0) {
                warnings.push(self.S.warn_zone.replace('{a}', self.students[u.s].name).replace('{b}', u.label));
            }
        });
        if (details) {
            var nb = {};
            g.edges.forEach(function(e) {
                var a = asg[e[0]], b = asg[e[1]];
                if (a >= 0 && b >= 0 && e[2] >= 0.6) {
                    nb[a + '-' + b] = nb[b + '-' + a] = true;
                }
            });
            var idxs = function(list) {
                return (list || []).map(function(id) {
                    return self.byid[id] ? self.byid[id].idx : -1;
                }).filter(function(i) {
                    return i >= 0 && pos[i] >= 0;
                });
            };
            this.state.rules.forEach(function(r) {
                if (r.type !== 'apart' && r.type !== 'together') {
                    return;
                }
                var A = idxs(r.a), group = !r.b || !r.b.length, B = group ? A : idxs(r.b);
                if (r.type === 'apart') {
                    A.forEach(function(a) {
                        B.forEach(function(b) {
                            if (a !== b && (!group || a < b) && nb[a + '-' + b]) {
                                warnings.push(self.S.warn_apart.replace('{a}', self.students[a].name)
                                    .replace('{b}', self.students[b].name));
                            }
                        });
                    });
                    return;
                }
                if (B.length < (group ? 2 : 1)) {
                    return;
                }
                A.forEach(function(a) {
                    var ok = B.some(function(b) {
                        return a !== b && nb[a + '-' + b];
                    });
                    if (!ok) {
                        warnings.push(self.S.warn_together.replace('{a}', self.students[a].name)
                            .replace('{b}', B.filter(function(b) {
                                return b !== a;
                            }).map(function(b) {
                                return self.students[b].name;
                            }).join(', ')));
                    }
                });
            });
            if (this.data.hasanswers) {
                for (var k = 0; k < n; k++) {
                    if (this.isolated[k] && pos[k] >= 0 && !goodneighbour[k]) {
                        warnings.push(self.S.warn_isolated.replace('{a}', self.students[k].name));
                    }
                }
            }
        }
        return {score: total, warnings: warnings};
    };

    /**
     * Pair matrix including the teacher's pair rules.
     *
     * @return {Array}
     */
    Seating.prototype.pairMatrix = function() {
        var n = this.students.length, P = [], self = this, S = this.S;
        for (var a = 0; a < n; a++) {
            P.push(new Float32Array(n));
            for (var b = 0; b < n; b++) {
                P[a][b] = a === b ? 0 : this.pairScore(a, b);
            }
        }
        this.unary = [];
        var idxs = function(list) {
            return (list || []).map(function(id) {
                return self.byid[id] ? self.byid[id].idx : -1;
            }).filter(function(i) {
                return i >= 0;
            });
        };
        this.state.rules.forEach(function(r) {
            var A = idxs(r.a);
            if (UNARY.indexOf(r.type) >= 0) {
                var isrow = ROWTYPES.indexOf(r.type) >= 0;
                var row = isrow ? r.type : (r.pos || 'any');
                var col = isrow ? (r.pos || 'any') : r.type;
                var label = S['rule_' + r.type] + (r.pos && r.pos !== 'any' ? ' (' + S['pos_' + r.pos] + ')' : '');
                A.forEach(function(a) {
                    self.unary.push({s: a, row: row, col: col, label: label});
                });
                return;
            }
            var B = r.b && r.b.length ? idxs(r.b) : A;
            // With one partner the bond counts fully; with several, being next to one of them is enough.
            var v = r.type === 'apart' ? -1000 : 120 / Math.max(1, Math.min(B.length, 3) - (B === A ? 1 : 0));
            A.forEach(function(a) {
                B.forEach(function(b) {
                    if (a === b || (B === A && b < a)) {
                        return;
                    }
                    P[a][b] += v;
                    P[b][a] += v;
                });
            });
        });
        return P;
    };

    /**
     * Current assignment as array.
     *
     * @return {Array}
     */
    Seating.prototype.currentArray = function() {
        var self = this;
        return this.geo.seats.map(function(k) {
            var id = self.state.assign[k];
            return id && self.byid[id] ? self.byid[id].idx : -1;
        });
    };

    /**
     * Optimise with simulated annealing. Locked seats stay where they are.
     */
    Seating.prototype.optimise = function() {
        var self = this;
        this.computeGeometry();
        var P = this.pairMatrix();
        var g = this.geo;
        var nseats = g.seats.length;
        var lockedstudents = {};
        var free = [];
        g.seats.forEach(function(k, i) {
            if (self.state.locked[k] && self.state.assign[k]) {
                lockedstudents[self.byid[self.state.assign[k]].idx] = true;
            } else {
                free.push(i);
            }
        });
        var tobeplaced = this.students.map(function(s) {
            return s.idx;
        }).filter(function(i) {
            return !lockedstudents[i];
        });
        var base = this.currentArray().map(function(v, i) {
            return self.state.locked[g.seats[i]] ? v : -1;
        });
        var best = null, bestscore = -Infinity;
        var restarts = 6, iters = Math.max(4000, nseats * 600);
        for (var rs = 0; rs < restarts; rs++) {
            var asg = base.slice();
            var pool = tobeplaced.slice();
            for (var i = pool.length - 1; i > 0; i--) {
                var j = Math.floor(Math.random() * (i + 1));
                var t = pool[i];
                pool[i] = pool[j];
                pool[j] = t;
            }
            var fr = free.slice().sort(function() {
                return Math.random() - 0.5;
            });
            for (var ii = 0; ii < fr.length; ii++) {
                asg[fr[ii]] = ii < pool.length ? pool[ii] : -1;
            }
            var cur = this.evaluate(asg, P, false).score;
            var temp = 30;
            for (var it = 0; it < iters && free.length > 1; it++) {
                var x = free[Math.floor(Math.random() * free.length)];
                var y = free[Math.floor(Math.random() * free.length)];
                if (x === y || (asg[x] < 0 && asg[y] < 0)) {
                    continue;
                }
                var tmp = asg[x];
                asg[x] = asg[y];
                asg[y] = tmp;
                var sc = this.evaluate(asg, P, false).score;
                if (sc >= cur || Math.random() < Math.exp((sc - cur) / temp)) {
                    cur = sc;
                } else {
                    asg[y] = asg[x];
                    asg[x] = tmp;
                }
                temp = Math.max(0.05, temp * 0.9993);
            }
            if (cur > bestscore) {
                bestscore = cur;
                best = asg.slice();
            }
        }
        this.applyArray(best || base);
    };

    Seating.prototype.applyArray = function(asg) {
        var self = this;
        var newassign = {};
        asg.forEach(function(s, i) {
            if (s >= 0) {
                newassign[self.geo.seats[i]] = self.students[s].id;
            }
        });
        this.state.assign = newassign;
    };

    Seating.prototype.fillOrdered = function(order) {
        this.computeGeometry();
        var self = this;
        var board = this.state.board;
        var seats = this.geo.seats.slice().sort(function(a, b) {
            var pa = a.split(',').map(Number), pb = b.split(',').map(Number);
            var oa = orient(pa[0], pa[1], board), ob = orient(pb[0], pb[1], board);
            return oa[0] - ob[0] || oa[1] - ob[1];
        });
        var lockedids = {};
        var assign = {};
        Object.keys(this.state.locked).forEach(function(k) {
            if (self.state.assign[k]) {
                assign[k] = self.state.assign[k];
                lockedids[self.state.assign[k]] = true;
            }
        });
        var list = order.filter(function(s) {
            return !lockedids[s.id];
        });
        seats.forEach(function(k) {
            if (assign[k] || !list.length) {
                return;
            }
            assign[k] = list.shift().id;
        });
        this.state.assign = assign;
    };

    // ---------------------------------------------------------------------------------------------------------------
    // Rendering.

    Seating.prototype.render = function() {
        var self = this, S = this.S;
        this.root.innerHTML = '';
        // Drop stale assignments.
        var seatset = {};
        this.state.seats.forEach(function(k) {
            seatset[k] = true;
        });
        Object.keys(this.state.assign).forEach(function(k) {
            if (!seatset[k]) {
                delete self.state.assign[k];
                delete self.state.locked[k];
            }
        });
        this.computeGeometry();

        var side = h('div', {'class': 'sociogram-seating-side d-print-none'});
        var main = h('div', {'class': 'sociogram-seating-main'});
        this.root.appendChild(h('div', {'class': 'sociogram-seating-wrap sociogram-photo-' + this.view.size +
            (this.view.photos ? ' sociogram-withphotos' : '') + (this.view.printphotos ? '' : ' sociogram-noprintphotos')},
            [side, main]));


        // Room.
        var presetSel = h('select', {'class': 'form-select form-select-sm', 'aria-label': S.layout});
        ['duos', 'dtd', 'rows3', 'threes', 'fours', 'fives', 'sixes', 'horseshoe', 'singles', 'empty'].forEach(function(p) {
            presetSel.appendChild(h('option', {value: p, text: S['preset_' + p]}));
        });
        presetSel.value = this.presettype || 'duos';
        var countInput;
        var applyPreset = function() {
            self.presettype = presetSel.value;
            var p = rotate(preset(presetSel.value, parseInt(countInput.value, 10) || self.students.length),
                self.state.board);
            self.state.rows = Math.max(p.rows, 1);
            self.state.cols = Math.max(p.cols, 1);
            self.state.seats = p.seats;
            self.state.assign = {};
            self.state.locked = {};
            if (presetSel.value === 'empty') {
                self.mode = 'seats';
            }
            self.render();
        };
        presetSel.addEventListener('change', applyPreset);
        var boardSel = h('select', {'class': 'form-select form-select-sm', 'aria-label': S.board});
        BOARDS.forEach(function(b) {
            boardSel.appendChild(h('option', {value: b, text: S['board_' + b]}));
        });
        boardSel.value = this.state.board;
        boardSel.addEventListener('change', function() {
            // Turn the tables with the board, so that the front stays in front.
            var from = BOARDS.indexOf(self.state.board), to = boardSel.value;
            var back = {top: 'top', bottom: 'bottom', left: 'right', right: 'left'}[self.state.board];
            var p = rotate(rotate({rows: self.state.rows, cols: self.state.cols, seats: self.state.seats}, back), to);
            var map = {};
            self.state.seats.forEach(function(k, i) {
                map[k] = p.seats[i];
            });
            var assign = {}, locked = {};
            Object.keys(self.state.assign).forEach(function(k) {
                if (map[k]) {
                    assign[map[k]] = self.state.assign[k];
                }
            });
            Object.keys(self.state.locked).forEach(function(k) {
                if (map[k]) {
                    locked[map[k]] = true;
                }
            });
            if (from >= 0) {
                self.state.rows = p.rows;
                self.state.cols = p.cols;
                self.state.seats = p.seats;
                self.state.assign = assign;
                self.state.locked = locked;
            }
            self.state.board = to;
            self.render();
        });
        var roomInput = h('input', {type: 'text', 'class': 'form-control form-control-sm', value: this.state.roomname,
            maxlength: 255, 'aria-label': S.roomname});
        roomInput.addEventListener('input', function() {
            self.state.roomname = roomInput.value;
        });
        var versionInput = h('input', {type: 'text', 'class': 'form-control form-control-sm', value: this.state.layoutname,
            maxlength: 255, 'aria-label': S.versionname});
        versionInput.addEventListener('input', function() {
            self.state.layoutname = versionInput.value;
        });
        countInput = h('input', {type: 'number', min: 1, max: 80, value: this.seatcount || this.students.length,
            'aria-label': S.seatcount, 'class': 'form-control form-control-sm', style: 'width:5em'});
        countInput.addEventListener('change', function() {
            self.seatcount = parseInt(countInput.value, 10) || self.students.length;
            applyPreset();
        });
        var rowsInput = h('input', {type: 'number', min: 1, max: 30, value: this.state.rows, 'aria-label': S.rows,
            'class': 'form-control form-control-sm', style: 'width:4.5em'});
        var colsInput = h('input', {type: 'number', min: 1, max: 30, value: this.state.cols, 'aria-label': S.cols,
            'class': 'form-control form-control-sm', style: 'width:4.5em'});
        var resize = function() {
            self.state.rows = Math.max(1, Math.min(30, parseInt(rowsInput.value, 10) || 1));
            self.state.cols = Math.max(1, Math.min(30, parseInt(colsInput.value, 10) || 1));
            self.state.seats = self.state.seats.filter(function(k) {
                var p = k.split(',').map(Number);
                return p[0] < self.state.rows && p[1] < self.state.cols;
            });
            self.render();
        };
        rowsInput.addEventListener('change', resize);
        colsInput.addEventListener('change', resize);
        var modeBtn = h('button', {type: 'button', 'class': 'btn btn-sm ' +
            (this.mode === 'seats' ? 'btn-warning' : 'btn-outline-secondary'),
            text: this.mode === 'seats' ? S.editmode_students : S.editmode_seats,
            onclick: function() {
                self.mode = self.mode === 'seats' ? 'students' : 'seats';
                self.selected = null;
                self.render();
            }});
        side.appendChild(h('div', {'class': 'card mb-3'}, [h('div', {'class': 'card-body'}, [
            h('h5', {'class': 'card-title'}, [S.room + ' ',
                h('span', {'class': 'badge bg-primary-subtle text-primary-emphasis border border-primary small',
                    text: S.thisroom})]),
            h('label', {'class': 'small mb-1', text: S.roomname}), roomInput,
            h('label', {'class': 'small mb-1 mt-2', text: S.versionname}), versionInput,
            h('div', {'class': 'small mt-1 ' + (this.data.sharedwith && this.data.sharedwith.length ? 'text-warning-emphasis' :
                'text-muted'), text: this.data.sharedwith && this.data.sharedwith.length ?
                S.sharedwith.replace('{a}', this.data.sharedwith.join(', ')) : S.notshared}),
            h('label', {'class': 'small mb-1 mt-2', text: S.board}), boardSel,
            h('label', {'class': 'small mb-1 mt-2', text: S.layout}), presetSel,
            h('div', {'class': 'd-flex gap-2 align-items-center mt-2'}, [
                h('label', {'class': 'small mb-0', text: S.seatcount}), countInput
            ]),
            h('div', {'class': 'd-flex gap-2 align-items-center mt-2'}, [
                h('label', {'class': 'small mb-0', text: S.rows}), rowsInput,
                h('label', {'class': 'small mb-0', text: S.cols}), colsInput
            ]),
            h('div', {'class': 'mt-2'}, [modeBtn]),
            h('div', {'class': 'small text-muted mt-1', text: this.mode === 'seats' ? S.editseatshelp : S.dragsthelp}),
            h('div', {'class': 'small text-muted mt-1', text: S.seats + ': ' + this.state.seats.length + ' · ' +
                S.students + ': ' + this.students.length})
        ])]));

        // Goals.
        // Display.
        var photosCb = h('input', {type: 'checkbox', 'class': 'form-check-input', id: 'sociogram-photos'});
        photosCb.checked = this.view.photos;
        photosCb.addEventListener('change', function() {
            self.view.photos = photosCb.checked;
            self.savePref('photos', photosCb.checked ? 1 : 0);
            self.render();
        });
        var sizeSel = h('select', {'class': 'form-select form-select-sm', 'aria-label': S.photosize});
        ['s', 'm', 'l'].forEach(function(z) {
            sizeSel.appendChild(h('option', {value: z, text: S['photosize_' + z]}));
        });
        sizeSel.value = this.view.size;
        sizeSel.addEventListener('change', function() {
            self.view.size = sizeSel.value;
            self.savePref('photosize', sizeSel.value);
            self.render();
        });
        var nameSel = h('select', {'class': 'form-select form-select-sm', 'aria-label': S.namestyle});
        ['first', 'short', 'full'].forEach(function(z) {
            nameSel.appendChild(h('option', {value: z, text: S['namestyle_' + z]}));
        });
        nameSel.value = this.view.names;
        nameSel.addEventListener('change', function() {
            self.view.names = nameSel.value;
            self.savePref('namestyle', nameSel.value);
            self.render();
        });
        var printCb = h('input', {type: 'checkbox', 'class': 'form-check-input', id: 'sociogram-printphotos'});
        printCb.checked = this.view.printphotos;
        printCb.addEventListener('change', function() {
            self.view.printphotos = printCb.checked;
            self.savePref('printphotos', printCb.checked ? 1 : 0);
            self.render();
        });
        side.appendChild(h('div', {'class': 'card mb-3'}, [h('div', {'class': 'card-body'}, [
            h('h5', {'class': 'card-title', text: S.display}),
            h('div', {'class': 'form-check'}, [photosCb,
                h('label', {'class': 'form-check-label', 'for': 'sociogram-photos', text: S.showphotos})]),
            h('label', {'class': 'small mb-1 mt-2', text: S.photosize}), sizeSel,
            h('label', {'class': 'small mb-1 mt-2', text: S.namestyle}), nameSel,
            h('div', {'class': 'form-check mt-2'}, [printCb,
                h('label', {'class': 'form-check-label', 'for': 'sociogram-printphotos', text: S.printphotos})]),
            this.data.photosdisabled ? h('div', {'class': 'small text-muted mt-1', text: S.photosdisabled}) : null
        ])]));

        var classBadge = function() {
            return h('span', {'class': 'badge bg-success-subtle text-success-emphasis border border-success small',
                text: S.wholeclass});
        };
        var goalsBody = h('div', {'class': 'card-body'}, [h('h5', {'class': 'card-title'}, [S.goals + ' ', classBadge()])]);
        if (!this.data.hasanswers) {
            goalsBody.appendChild(h('div', {'class': 'small text-muted', text: S.noanswersseating}));
        } else {
            goalsBody.appendChild(h('div', {'class': 'small text-muted mb-2', text: S.goalshelp}));
            var pbtns = h('div', {'class': 'd-flex flex-wrap gap-1 mb-2'});
            var active = this.activePreset();
            Object.keys(GOALPRESETS).forEach(function(p) {
                pbtns.appendChild(h('button', {type: 'button', 'class': 'btn btn-sm ' +
                    (active === p ? 'btn-primary' : 'btn-outline-primary'), 'aria-pressed': active === p ? 'true' : 'false',
                    text: S['goalpreset_' + p], onclick: function() {
                        self.state.weights = Object.assign({}, GOALPRESETS[p]);
                        self.render();
                    }}));
            });
            goalsBody.appendChild(pbtns);
            this.availableGoals().forEach(function(gname) {
                var val = h('span', {'class': 'badge bg-light text-dark border ms-1', text: self.state.weights[gname]});
                var inp = h('input', {type: 'range', min: 0, max: 10, step: 1, value: self.state.weights[gname],
                    'class': 'form-range', 'aria-label': S['goal_' + gname]});
                inp.addEventListener('input', function() {
                    self.state.weights[gname] = parseInt(inp.value, 10);
                    val.textContent = inp.value;
                    self.updateStatus();
                });
                inp.addEventListener('change', function() {
                    // Show whether the sliders still match a preset.
                    self.render();
                });
                goalsBody.appendChild(h('div', {'class': 'mb-1'}, [
                    h('label', {'class': 'small mb-0', text: S['goal_' + gname]}), val, inp]));
            });
        }
        side.appendChild(h('div', {'class': 'card mb-3'}, [goalsBody]));

        // Rules.
        var rulesBody = h('div', {'class': 'card-body'}, [h('h5', {'class': 'card-title'}, [S.rules + ' ', classBadge()])]);
        if (!this.rf) {
            this.rf = {a: [], b: [], type: 'apart', pos: 'any', open: null};
        }
        var rf = this.rf;
        var sorted = self.students.slice().sort(function(a, b) {
            return a.name.localeCompare(b.name);
        });
        var ul = h('ul', {'class': 'list-unstyled small mb-2'});
        if (!this.state.rules.length) {
            ul.appendChild(h('li', {'class': 'text-muted', text: S.norules}));
        }
        this.state.rules.forEach(function(r, i) {
            ul.appendChild(h('li', {'class': 'd-flex justify-content-between align-items-start gap-2 py-1 border-bottom'}, [
                h('span', {text: self.ruleText(r)}),
                h('button', {type: 'button', 'class': 'btn btn-link btn-sm text-danger p-0', text: '✕',
                    title: S.remove, 'aria-label': S.remove, onclick: function() {
                        self.state.rules.splice(i, 1);
                        self.render();
                    }})
            ]));
        });
        rulesBody.appendChild(ul);

        // Multi-select student picker: chips on a button, a checklist with search when open.
        var picker = function(which, placeholder) {
            var other = which === 'a' ? rf.b : rf.a;
            var btn = h('button', {type: 'button', 'class': 'form-select form-select-sm text-start sociogram-pick',
                'aria-expanded': rf.open === which ? 'true' : 'false'});
            if (rf[which].length) {
                rf[which].forEach(function(id) {
                    btn.appendChild(h('span', {'class': 'badge bg-primary-subtle text-dark me-1 mb-1',
                        text: self.byid[id].name}));
                });
            } else {
                btn.appendChild(h('span', {'class': 'text-muted', text: placeholder}));
            }
            btn.addEventListener('click', function() {
                rf.open = rf.open === which ? null : which;
                self.render();
            });
            var wrap = h('div', {}, [btn]);
            if (rf.open !== which) {
                return wrap;
            }
            var count = h('span', {text: S.nchosen.replace('{a}', rf[which].length)});
            var search = h('input', {type: 'search', 'class': 'form-control form-control-sm border-0 border-bottom',
                placeholder: S.searchstudent, 'aria-label': S.searchstudent});
            var list = h('ul', {'class': 'list-unstyled mb-0 sociogram-picklist'});
            sorted.forEach(function(st) {
                if (other.indexOf(st.id) >= 0) {
                    return;
                }
                var cb = h('input', {type: 'checkbox', 'class': 'form-check-input me-2', value: st.id});
                cb.checked = rf[which].indexOf(st.id) >= 0;
                cb.addEventListener('change', function() {
                    var pos = rf[which].indexOf(st.id);
                    if (cb.checked && pos < 0) {
                        rf[which].push(st.id);
                    } else if (!cb.checked && pos >= 0) {
                        rf[which].splice(pos, 1);
                    }
                    count.textContent = S.nchosen.replace('{a}', rf[which].length);
                });
                var li = h('li', {}, [h('label', {'class': 'd-flex align-items-center px-2 py-1 mb-0'},
                    [cb, st.name])]);
                li.dataset.name = st.name.toLowerCase();
                list.appendChild(li);
            });
            search.addEventListener('input', function() {
                var q = search.value.toLowerCase();
                Array.prototype.forEach.call(list.children, function(li) {
                    li.style.display = li.dataset.name.indexOf(q) >= 0 ? '' : 'none';
                });
            });
            var setall = function(on) {
                rf[which] = on ? sorted.filter(function(st) {
                    return other.indexOf(st.id) < 0;
                }).map(function(st) {
                    return st.id;
                }) : [];
                self.render();
            };
            wrap.appendChild(h('div', {'class': 'border rounded mt-1 bg-white sociogram-pickpop'}, [
                search,
                h('div', {'class': 'd-flex justify-content-between align-items-center px-2 small text-muted border-bottom'}, [
                    count,
                    h('span', {}, [
                        h('button', {type: 'button', 'class': 'btn btn-link btn-sm', text: S.selectall,
                            onclick: function() {
                                setall(true);
                            }}),
                        h('button', {type: 'button', 'class': 'btn btn-link btn-sm', text: S.selectnone,
                            onclick: function() {
                                setall(false);
                            }}),
                        h('button', {type: 'button', 'class': 'btn btn-link btn-sm', text: S.done,
                            onclick: function() {
                                rf.open = null;
                                self.render();
                            }})
                    ])
                ]),
                list
            ]));
            setTimeout(function() {
                search.focus();
            }, 0);
            return wrap;
        };

        var unary = UNARY.indexOf(rf.type) >= 0;
        var rt = h('select', {'class': 'form-select form-select-sm', 'aria-label': S.rules});
        ['together', 'apart', 'front', 'back', 'left', 'mid', 'right'].forEach(function(t) {
            rt.appendChild(h('option', {value: t, text: S['rule_' + t]}));
        });
        rt.value = rf.type;
        rt.addEventListener('change', function() {
            rf.type = rt.value;
            rf.pos = 'any';
            if (UNARY.indexOf(rf.type) >= 0) {
                rf.b = [];
            }
            rf.open = null;
            self.render();
        });
        var parts = [
            h('label', {'class': 'small mb-0', text: S.students}),
            picker('a', S.choosestudents),
            h('label', {'class': 'small mb-0 mt-1', text: S.rule}),
            rt
        ];
        if (unary) {
            var isrow = ROWTYPES.indexOf(rf.type) >= 0;
            var ps = h('select', {'class': 'form-select form-select-sm'});
            (isrow ? COLPOS : ROWPOS).forEach(function(p) {
                ps.appendChild(h('option', {value: p, text: S['pos_' + p]}));
            });
            ps.value = rf.pos;
            ps.addEventListener('change', function() {
                rf.pos = ps.value;
            });
            parts.push(h('label', {'class': 'small mb-0 mt-1', text: isrow ? S.poscol : S.posrow}), ps);
        } else {
            parts.push(h('label', {'class': 'small mb-0 mt-1', text: S.rulepartners}), picker('b', S.choosestudentsb));
        }
        var hint;
        if (rf.type === 'together') {
            hint = rf.b.length ? S.hint_together : S.hint_together_group;
        } else if (rf.type === 'apart') {
            hint = rf.b.length ? S.hint_apart : S.hint_apart_group;
        } else {
            hint = S.hint_unary;
        }
        parts.push(h('div', {'class': 'small text-muted', text: hint}));
        parts.push(h('button', {type: 'button', 'class': 'btn btn-sm btn-secondary mt-1', text: S.addrule,
            onclick: function() {
                if (!rf.a.length || (!unary && !rf.b.length && rf.a.length < 2)) {
                    return;
                }
                var rule = unary ? {type: rf.type, a: rf.a.slice(), pos: rf.pos} :
                    {type: rf.type, a: rf.a.slice(), b: rf.b.slice()};
                self.state.rules.push(normaliseRule(rule));
                rf.a = [];
                rf.b = [];
                rf.open = null;
                self.render();
            }}));
        rulesBody.appendChild(h('div', {'class': 'd-flex flex-column gap-1'}, parts));
        side.appendChild(h('div', {'class': 'card mb-3'}, [rulesBody]));

        // Actions.
        var calcBtn = h('button', {type: 'button', 'class': 'btn btn-primary', text: S.calculate});
        calcBtn.addEventListener('click', function() {
            calcBtn.disabled = true;
            calcBtn.textContent = S.calculating;
            setTimeout(function() {
                self.optimise();
                self.render();
            }, 30);
        });
        var submit = function() {
            var form = document.getElementById('sociogram-saveform');
            form.elements.data.value = JSON.stringify(self.serialise());
            form.submit();
        };
        var saveBtns = [h('button', {type: 'button', 'class': 'btn btn-sm btn-success', text: S.save,
            onclick: submit})];
        var calcAllBtn = null;
        if (this.data.alsoused && this.data.alsoused.length) {
            calcAllBtn = h('button', {type: 'button', 'class': 'btn btn-outline-primary', text: S.calculateall,
                title: S.calculateallhelp});
            calcAllBtn.addEventListener('click', function() {
                calcAllBtn.disabled = true;
                calcAllBtn.textContent = S.calculating;
                setTimeout(function() {
                    self.optimise();
                    self.optimiseOthers();
                    self.render();
                }, 30);
            });
        }
        main.appendChild(h('div', {'class': 'd-flex flex-wrap gap-2 align-items-center mb-2 d-print-none'}, [
            calcBtn, calcAllBtn,
            h('button', {type: 'button', 'class': 'btn btn-outline-secondary', text: S.random, onclick: function() {
                var order = self.students.slice().sort(function() {
                    return Math.random() - 0.5;
                });
                self.fillOrdered(order);
                self.render();
            }}),
            h('button', {type: 'button', 'class': 'btn btn-outline-secondary', text: S.alphabetical, onclick: function() {
                self.fillOrdered(self.students.slice().sort(function(a, b) {
                    return a.name.localeCompare(b.name);
                }));
                self.render();
            }}),
            h('button', {type: 'button', 'class': 'btn btn-outline-secondary', text: S.clearall, onclick: function() {
                var keep = {};
                Object.keys(self.state.locked).forEach(function(k) {
                    if (self.state.assign[k]) {
                        keep[k] = self.state.assign[k];
                    }
                });
                self.state.assign = keep;
                self.render();
            }}),
            h('button', {type: 'button', 'class': 'btn btn-outline-secondary', text: S.print, onclick: function() {
                window.print();
            }}),
            this.data.pdfurl ? h('button', {type: 'button', 'class': 'btn btn-outline-secondary', text: S.savepdf,
                onclick: function() {
                    self.exportPdf();
                }}) : null
        ]));
        var pending = Object.keys(this.others).length;
        main.appendChild(h('div', {'class': 'd-flex flex-wrap gap-2 align-items-center mb-3 d-print-none'},
            saveBtns.concat([pending ? h('span', {'class': 'small text-warning-emphasis',
                text: S.unsaved.replace('{a}', pending)}) : null])));

        // Print title.
        main.appendChild(h('h3', {'class': 'd-none d-print-block',
            text: (this.data.groupname ? this.data.groupname + ' — ' : '') + this.state.roomname +
                (this.state.layoutname ? ' · ' + this.state.layoutname : '')}));

        // Grid.

        var seatset2 = {};
        var usedcols = {}, usedrows = {};
        this.state.seats.forEach(function(k) {
            seatset2[k] = true;
            var p = k.split(',');
            usedrows[p[0]] = true;
            usedcols[p[1]] = true;
        });
        // Empty rows and columns are narrow aisles, except while editing tables.
        var colsT = [], rowsT = [], minw = 0;
        for (var ci = 0; ci < this.state.cols; ci++) {
            colsT.push(this.mode === 'seats' || usedcols[ci] ? 'minmax(0, 1fr)' : '22px');
            minw += this.mode === 'seats' || usedcols[ci] ? 74 : 26;
        }
        for (var ri = 0; ri < this.state.rows; ri++) {
            rowsT.push(this.mode === 'seats' || usedrows[ri] ? 'minmax(52px, auto)' : '18px');
        }
        var grid = h('div', {'class': 'sociogram-grid' + (this.mode === 'seats' ? ' editing' : ''),
            style: 'grid-template-columns: ' + colsT.join(' ') + '; grid-template-rows: ' + rowsT.join(' ') +
                '; --sociogram-minw: ' + minw + 'px;'});
        for (var r = 0; r < this.state.rows; r++) {
            for (var c = 0; c < this.state.cols; c++) {
                grid.appendChild(this.renderCell(r, c, !!seatset2[key(r, c)]));
            }
        }
        var boardbar = h('div', {'class': 'sociogram-board', text: S.boardlabel});
        var horizontal = this.state.board === 'top' || this.state.board === 'bottom';
        var first = this.state.board === 'top' || this.state.board === 'left';
        main.appendChild(h('div', {'class': 'sociogram-room sociogram-board-' + this.state.board +
            (horizontal ? '' : ' sociogram-room-side')}, first ? [boardbar, grid] : [grid, boardbar]));
        main.appendChild(this.printInfo());

        // Unplaced.
        var placed = {};
        Object.keys(this.state.assign).forEach(function(k) {
            placed[self.state.assign[k]] = true;
        });
        var unplaced = this.students.filter(function(s) {
            return !placed[s.id];
        });
        var pool = h('div', {'class': 'sociogram-pool d-print-none'});
        pool.addEventListener('dragover', function(e) {
            e.preventDefault();
        });
        pool.addEventListener('drop', function(e) {
            e.preventDefault();
            var from = e.dataTransfer.getData('text/plain');
            if (from && from.indexOf('seat:') === 0) {
                var k = from.substring(5);
                delete self.state.assign[k];
                delete self.state.locked[k];
                self.render();
            }
        });
        unplaced.forEach(function(s) {
            pool.appendChild(self.chip(s, null));
        });
        main.appendChild(h('div', {'class': 'mt-3 d-print-none'}, [
            h('h5', {text: S.unplaced + ' (' + unplaced.length + ')'}), pool]));

        this.status = h('div', {'class': 'mt-3 d-print-none'});
        main.appendChild(this.status);
        this.updateStatus();
    };

    /**
     * Goals that make sense for the questions of this activity.
     *
     * @return {String[]}
     */
    Seating.prototype.availableGoals = function() {
        var qt = this.data.qtypes || [];
        var has = function(list) {
            return list.some(function(t) {
                return qt.indexOf(t) >= 0;
            });
        };
        var goals = [];
        if (has(['workpos'])) {
            goals.push('work');
        }
        if (has(['socialpos', 'otherpos'])) {
            goals.push('friends');
        }
        if (has(NEG)) {
            goals.push('conflict');
        }
        goals.push('isolated');
        if (has(['learnfrom', 'canhelp'])) {
            goals.push('learn');
        }
        goals.push('mix');
        return goals;
    };

    /**
     * The goal preset that matches the sliders, if any.
     *
     * @return {String|null}
     */
    Seating.prototype.activePreset = function() {
        var w = this.state.weights;
        var found = null;
        Object.keys(GOALPRESETS).forEach(function(p) {
            var same = Object.keys(GOALPRESETS[p]).every(function(g) {
                return (w[g] || 0) === GOALPRESETS[p][g];
            });
            if (same && !found) {
                found = p;
            }
        });
        return found;
    };

    /**
     * Goals and rules as lines of text, for print and PDF.
     *
     * @return {Object} {goals: [], rules: []}
     */
    Seating.prototype.summary = function() {
        var S = this.S, self = this, goals = [];
        if (this.data.hasanswers) {
            var p = this.activePreset();
            if (p) {
                goals.push(S.goalpresetused.replace('{a}', S['goalpreset_' + p]));
            }
            this.availableGoals().forEach(function(g) {
                if (self.state.weights[g] && S['goal_' + g]) {
                    goals.push(S['goal_' + g] + ': ' + self.state.weights[g]);
                }
            });
        }
        return {goals: goals, rules: this.state.rules.map(function(r) {
            return self.ruleText(r);
        })};
    };

    /**
     * Room, goals and own rules under the plan; only printed.
     *
     * @return {HTMLElement}
     */
    Seating.prototype.printInfo = function() {
        var S = this.S, sum = this.summary();
        var col = function(title, lines, none) {
            return h('div', {'class': 'sociogram-printcol'}, [h('strong', {text: title}),
                lines.length ? h('ul', {}, lines.map(function(l) {
                    return h('li', {text: l});
                })) : h('div', {text: none})]);
        };
        return h('div', {'class': 'sociogram-printinfo d-none d-print-flex'}, [
            col(S.room, [this.state.roomname + (this.state.layoutname ? ' · ' + this.state.layoutname : ''),
                S.board + ': ' + S['board_' + this.state.board]], ''),
            col(S.goals, sum.goals, S.noanswersseating),
            col(S.rules, sum.rules, S.norules)
        ]);
    };

    /**
     * Open the PDF of the current plan (also when it is not saved yet).
     */
    Seating.prototype.exportPdf = function() {
        var sum = this.summary();
        var payload = this.serialise();
        payload.goaltexts = sum.goals;
        payload.ruletexts = sum.rules;
        payload.names = this.view.names;
        payload.photos = this.view.photos && this.view.printphotos ? 1 : 0;
        var form = h('form', {method: 'post', action: this.data.pdfurl, target: '_blank', 'class': 'd-none'}, [
            h('input', {type: 'hidden', name: 'sesskey', value: M.cfg.sesskey}),
            h('input', {type: 'hidden', name: 'data', value: JSON.stringify(payload)})
        ]);
        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    };

    Seating.prototype.displayName = function(s) {
        if (this.view.names === 'full') {
            return s.full;
        }
        return this.view.names === 'first' ? s.first : s.name;
    };

    /**
     * Profile picture, or a circle with initials when the student has none.
     *
     * @param {Object} s student
     * @return {HTMLElement}
     */
    Seating.prototype.avatar = function(s) {
        if (s.photo) {
            return h('img', {'class': 'sociogram-photo', src: s.photo, alt: '', loading: 'lazy'});
        }
        return h('span', {'class': 'sociogram-photo sociogram-initials', text: s.initials || '?', 'aria-hidden': 'true'});
    };

    /**
     * Remember a display choice for this teacher.
     *
     * @param {String} name
     * @param {String|Number} value
     */
    Seating.prototype.savePref = function(name, value) {
        try {
            UserRepo.setUserPreference('mod_sociogram_' + name, value).catch(function() {
                return null;
            });
        } catch (e) {
            // Not saved: the choice still works on this page.
        }
    };

    Seating.prototype.chip = function(s, seatkey) {
        var self = this;
        var locked = seatkey && this.state.locked[seatkey];
        var chip = h('div', {'class': 'sociogram-chip' + (locked ? ' locked' : '') +
            (this.selected && this.selected.id === s.id ? ' selected' : ''), draggable: 'true', title: s.full,
            tabindex: 0, role: 'button'}, [this.view.photos ? this.avatar(s) : null,
                h('span', {'class': 'name', text: this.displayName(s)})]);
        if (seatkey) {
            var lockbtn = h('button', {type: 'button', 'class': 'lockbtn d-print-none', text: locked ? '🔒' : '🔓',
                title: locked ? this.S.unlock : this.S.lock, 'aria-label': locked ? this.S.unlock : this.S.lock});
            lockbtn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (self.state.locked[seatkey]) {
                    delete self.state.locked[seatkey];
                } else {
                    self.state.locked[seatkey] = true;
                }
                self.render();
            });
            chip.appendChild(lockbtn);
        }
        chip.addEventListener('dragstart', function(e) {
            e.dataTransfer.setData('text/plain', seatkey ? 'seat:' + seatkey : 'student:' + s.id);
        });
        // Click-to-swap (also works on tablets).
        var pick = function(e) {
            if (self.mode !== 'students') {
                return;
            }
            e.stopPropagation();
            if (self.selected) {
                self.move(self.selected, seatkey ? {seat: seatkey} : {student: s.id});
                self.selected = null;
            } else {
                self.selected = {id: s.id, seat: seatkey};
            }
            self.render();
        };
        chip.addEventListener('click', pick);
        chip.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                pick(e);
            }
        });
        return chip;
    };

    /**
     * Move a student (picked from a seat or from the pool) to a seat; swap when occupied.
     *
     * @param {Object} src {id, seat}
     * @param {Object} dst {seat} or {student}
     */
    Seating.prototype.move = function(src, dst) {
        var A = this.state.assign;
        var dstseat = dst.seat;
        if (!dstseat && dst.student) {
            // Target is a chip in the pool or a seat holding that student.
            Object.keys(A).forEach(function(k) {
                if (A[k] === dst.student) {
                    dstseat = k;
                }
            });
            if (!dstseat) {
                return;
            }
        }
        if (src.seat === dstseat) {
            return;
        }
        var other = A[dstseat];
        if (src.seat) {
            if (other) {
                A[src.seat] = other;
            } else {
                delete A[src.seat];
            }
            var l1 = !!this.state.locked[src.seat], l2 = !!this.state.locked[dstseat];
            delete this.state.locked[src.seat];
            delete this.state.locked[dstseat];
            if (l1) {
                this.state.locked[dstseat] = true;
            }
            if (l2 && other) {
                this.state.locked[src.seat] = true;
            }
        } else {
            delete this.state.locked[dstseat];
        }
        A[dstseat] = src.id;
    };

    Seating.prototype.renderCell = function(r, c, isseat) {
        var self = this, k = key(r, c);
        var cell = h('div', {'class': 'sociogram-cell' + (isseat ? ' seat' : ' empty')});
        if (this.mode === 'seats') {
            cell.setAttribute('role', 'button');
            cell.setAttribute('tabindex', 0);
            var toggle = function() {
                var i = self.state.seats.indexOf(k);
                if (i >= 0) {
                    self.state.seats.splice(i, 1);
                } else {
                    self.state.seats.push(k);
                }
                self.render();
            };
            cell.addEventListener('click', toggle);
            cell.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    toggle();
                }
            });
            if (isseat && this.state.assign[k]) {
                cell.appendChild(h('span', {'class': 'small', text: this.byid[this.state.assign[k]].name}));
            }
            return cell;
        }
        if (!isseat) {
            return cell;
        }
        var sid = this.state.assign[k];
        if (sid && this.byid[sid]) {
            cell.appendChild(this.chip(this.byid[sid], k));
        }
        cell.addEventListener('dragover', function(e) {
            e.preventDefault();
            cell.classList.add('over');
        });
        cell.addEventListener('dragleave', function() {
            cell.classList.remove('over');
        });
        cell.addEventListener('drop', function(e) {
            e.preventDefault();
            var from = e.dataTransfer.getData('text/plain');
            var src = null;
            if (from.indexOf('seat:') === 0) {
                var sk = from.substring(5);
                src = {id: self.state.assign[sk], seat: sk};
            } else if (from.indexOf('student:') === 0) {
                var id = parseInt(from.substring(8), 10);
                var cur = null;
                Object.keys(self.state.assign).forEach(function(kk) {
                    if (self.state.assign[kk] === id) {
                        cur = kk;
                    }
                });
                src = {id: id, seat: cur};
            }
            if (src && src.id) {
                self.move(src, {seat: k});
                self.render();
            }
        });
        cell.addEventListener('click', function() {
            if (self.selected) {
                self.move(self.selected, {seat: k});
                self.selected = null;
                self.render();
            }
        });
        return cell;
    };

    Seating.prototype.updateStatus = function() {
        if (!this.status) {
            return;
        }
        var S = this.S;
        this.computeGeometry();
        var P = this.pairMatrix();
        var res = this.evaluate(this.currentArray(), P, true);
        var placed = Object.keys(this.state.assign).length;
        var warnings = res.warnings.slice();
        if (this.state.seats.length < this.students.length) {
            warnings.unshift(S.warn_noseats.replace('{a}', this.students.length - this.state.seats.length));
        } else if (placed < this.students.length) {
            warnings.unshift(S.warn_unplaced.replace('{a}', this.students.length - placed));
        }
        this.status.innerHTML = '';
        this.status.appendChild(h('h5', {text: S.warnings}));
        if (!warnings.length) {
            this.status.appendChild(h('div', {'class': 'text-success small', text: S.nowarnings}));
        } else {
            var ul = h('ul', {'class': 'small text-danger'});
            warnings.forEach(function(w) {
                ul.appendChild(h('li', {text: w}));
            });
            this.status.appendChild(ul);
        }
        if (this.data.hasanswers) {
            this.status.appendChild(h('div', {'class': 'small text-muted', text: S.score + ': ' +
                Math.round(res.score)}));
        }
    };

    Seating.prototype.serialise = function() {
        return {
            rows: this.state.rows,
            cols: this.state.cols,
            seats: this.state.seats,
            assign: this.state.assign,
            locked: Object.keys(this.state.locked),
            rules: this.state.rules,
            weights: this.state.weights,
            roomname: this.state.roomname,
            layoutname: this.state.layoutname,
            board: this.state.board,
            others: this.others
        };
    };

    return {
        /**
         * Init.
         *
         * @param {String} selector
         */
        init: function(selector) {
            var root = document.querySelector(selector);
            if (!root) {
                return;
            }
            new Seating(root);
            // Shrink the plan when printing so that it always fits on one landscape page.
            window.addEventListener('beforeprint', function() {
                var main = root.querySelector('.sociogram-seating-main');
                if (!main) {
                    return;
                }
                main.style.zoom = '';
                // A4 landscape with 10 mm margins leaves about 680 CSS pixels of height.
                var scale = Math.min(1, 660 / Math.max(main.scrollHeight, 1));
                if (scale < 1) {
                    main.style.zoom = scale;
                }
            });
            window.addEventListener('afterprint', function() {
                var main = root.querySelector('.sociogram-seating-main');
                if (main) {
                    main.style.zoom = '';
                }
            });
            var del = document.getElementById('sociogram-deleteplan');
            if (del) {
                // Two-step delete without a browser dialog.
                del.addEventListener('click', function(e) {
                    if (!del.dataset.armed) {
                        e.preventDefault();
                        del.dataset.armed = '1';
                        del.textContent = JSON.parse(root.dataset.seating).strings.confirmdelete;
                        del.classList.remove('btn-outline-danger');
                        del.classList.add('btn-danger');
                    }
                });
            }
        }
    };
});
