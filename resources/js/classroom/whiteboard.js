/**
 * DigiLearn Interactive Collaborative Whiteboard Engine
 * Built with Fabric.js, KaTeX math rendering, PDF.js slide loading, object ID tracking, and state snapshots.
 */

export class VirtualWhiteboard {
    constructor(canvasId, options = {}) {
        this.canvasId = canvasId;
        this.roomId = options.roomId || '';
        this.userId = options.userId || null;
        this.userName = options.userName || 'User';
        this.isTutor = options.isTutor || false;
        this.initialState = options.initialState || null;
        this.onSync = options.onSync || null;
        this.onPageChange = options.onPageChange || null;

        this.currentTool = 'pen';
        this.currentColor = '#2677B8';
        this.currentWidth = 3;
        this.isDrawing = false;
        this.isReceivingRemote = false;

        this.history = [];
        this.historyIndex = -1;
        this.isStateChanging = false;

        this.currentPage = 1;
        this.totalPages = 1;
        this.pdfDoc = null;
        this.currentPdfUrl = null;

        this.initCanvas();
    }

    generateObjectId() {
        return `obj-${this.userId || 'u'}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`;
    }

    ensureObjectId(obj) {
        if (obj && !obj.id) {
            obj.set('id', this.generateObjectId());
        }
        return obj;
    }

    serializeObject(obj) {
        this.ensureObjectId(obj);
        return obj.toObject(['id', 'name']);
    }

    exportSnapshot() {
        if (!this.canvas) return null;
        return JSON.stringify(this.canvas.toJSON(['id', 'name']));
    }

    emitSync(action, data, includeSnapshot = true) {
        if (!this.onSync || this.isReceivingRemote) return;
        const snapshot = includeSnapshot && action !== 'clear' ? this.exportSnapshot() : null;
        this.onSync(action, data, snapshot);
    }

    initCanvas() {
        const fb = window.fabric || (typeof fabric !== 'undefined' ? fabric : null);
        if (!fb) {
            console.warn('Fabric.js not loaded yet, retrying canvas init in 100ms...');
            setTimeout(() => this.initCanvas(), 100);
            return;
        }

        const container = document.getElementById('whiteboard-container');
        const width = container && container.clientWidth ? container.clientWidth : 1000;
        const height = container && container.clientHeight ? container.clientHeight : 650;

        const canvasEl = document.getElementById(this.canvasId);
        if (!canvasEl) {
            console.warn(`Canvas element #${this.canvasId} not found in DOM yet.`);
            return;
        }

        this.canvas = new fb.Canvas(this.canvasId, {
            width: width,
            height: height,
            isDrawingMode: true,
            backgroundColor: '#ffffff',
            selection: true,
            preserveObjectStacking: true,
        });

        this.setupBrush();
        this.setupEventListeners();
        window.addEventListener('resize', () => this.resizeCanvas());

        if (this.initialState) {
            this.loadSnapshot(this.initialState, false);
        } else {
            this.saveState();
        }
    }

    loadSnapshot(jsonState, broadcast = false) {
        if (!this.canvas || !jsonState) return;
        this.isStateChanging = true;
        this.isReceivingRemote = !broadcast;
        try {
            const parsed = typeof jsonState === 'string' ? JSON.parse(jsonState) : jsonState;
            this.canvas.loadFromJSON(parsed, () => {
                if (!this.canvas.backgroundColor) {
                    this.canvas.backgroundColor = '#ffffff';
                }
                this.canvas.renderAll();
                this.isStateChanging = false;
                this.isReceivingRemote = false;
                this.saveState();
                if (broadcast) {
                    this.emitSync('load-state', { json: parsed, page: this.currentPage }, false);
                }
            });
        } catch (err) {
            this.isStateChanging = false;
            this.isReceivingRemote = false;
            console.warn('Could not load saved whiteboard state:', err);
        }
    }

    setupBrush() {
        const fb = window.fabric || (typeof fabric !== 'undefined' ? fabric : null);
        if (!this.canvas || !fb) return;
        this.canvas.freeDrawingBrush = new fb.PencilBrush(this.canvas);
        this.canvas.freeDrawingBrush.color = this.currentColor;
        this.canvas.freeDrawingBrush.width = parseInt(this.currentWidth, 10);
    }

    setupEventListeners() {
        this.canvas.on('path:created', (e) => {
            if (this.isReceivingRemote) return;
            const serialized = this.serializeObject(e.path);
            this.saveState();
            this.emitSync('add-object', {
                object: serialized,
                page: this.currentPage,
            });
        });

        this.canvas.on('object:modified', (e) => {
            if (this.isReceivingRemote || !e.target) return;
            const serialized = this.serializeObject(e.target);
            this.saveState();
            this.emitSync('modify-object', {
                object: serialized,
                page: this.currentPage,
            });
        });

        this.canvas.on('mouse:down', (e) => this.handleMouseDown(e));
        this.canvas.on('mouse:move', (e) => this.handleMouseMove(e));
        this.canvas.on('mouse:up', (e) => this.handleMouseUp(e));
    }

    setTool(tool) {
        const fb = window.fabric || (typeof fabric !== 'undefined' ? fabric : null);
        this.currentTool = tool;
        this.canvas.isDrawingMode = false;
        this.canvas.selection = false;

        if (tool === 'select') {
            this.canvas.selection = true;
            this.canvas.defaultCursor = 'default';
        } else if (tool === 'pen' && fb) {
            this.canvas.isDrawingMode = true;
            this.canvas.freeDrawingBrush = new fb.PencilBrush(this.canvas);
            this.canvas.freeDrawingBrush.color = this.currentColor;
            this.canvas.freeDrawingBrush.width = parseInt(this.currentWidth, 10);
        } else if (tool === 'highlighter' && fb) {
            this.canvas.isDrawingMode = true;
            this.canvas.freeDrawingBrush = new fb.PencilBrush(this.canvas);
            this.canvas.freeDrawingBrush.color = this.hexToRgba(this.currentColor, 0.35);
            this.canvas.freeDrawingBrush.width = parseInt(this.currentWidth, 10) * 4;
        } else {
            this.canvas.defaultCursor = 'crosshair';
        }
    }

    setColor(color) {
        this.currentColor = color;
        if (this.canvas && this.canvas.freeDrawingBrush) {
            this.canvas.freeDrawingBrush.color = this.currentTool === 'highlighter'
                ? this.hexToRgba(color, 0.35)
                : color;
        }
    }

    setWidth(width) {
        this.currentWidth = width;
        if (this.canvas && this.canvas.freeDrawingBrush) {
            const mult = this.currentTool === 'highlighter' ? 4 : 1;
            this.canvas.freeDrawingBrush.width = parseInt(width, 10) * mult;
        }
    }

    handleMouseDown(e) {
        if (['select', 'pen', 'highlighter'].includes(this.currentTool)) return;

        const pointer = this.canvas.getPointer(e.e);
        this.origX = pointer.x;
        this.origY = pointer.y;
        this.isDrawing = true;

        const fb = window.fabric || (typeof fabric !== 'undefined' ? fabric : null);
        if (!fb || !this.canvas) return;

        if (this.currentTool === 'rect') {
            this.activeShape = new fb.Rect({
                id: this.generateObjectId(),
                left: this.origX,
                top: this.origY,
                originX: 'left',
                originY: 'top',
                width: 0,
                height: 0,
                fill: 'transparent',
                stroke: this.currentColor,
                strokeWidth: parseInt(this.currentWidth, 10),
                selectable: true,
            });
            this.canvas.add(this.activeShape);
        } else if (this.currentTool === 'circle') {
            this.activeShape = new fb.Ellipse({
                id: this.generateObjectId(),
                left: this.origX,
                top: this.origY,
                originX: 'left',
                originY: 'top',
                rx: 0,
                ry: 0,
                fill: 'transparent',
                stroke: this.currentColor,
                strokeWidth: parseInt(this.currentWidth, 10),
                selectable: true,
            });
            this.canvas.add(this.activeShape);
        } else if (this.currentTool === 'line') {
            const points = [this.origX, this.origY, this.origX, this.origY];
            this.activeShape = new fb.Line(points, {
                id: this.generateObjectId(),
                strokeWidth: parseInt(this.currentWidth, 10),
                stroke: this.currentColor,
                selectable: true,
            });
            this.canvas.add(this.activeShape);
        } else if (this.currentTool === 'text') {
            const text = new fb.IText('Type lesson notes here...', {
                id: this.generateObjectId(),
                left: this.origX,
                top: this.origY,
                fontFamily: 'Inter, sans-serif',
                fontSize: 18,
                fill: this.currentColor,
                selectable: true,
            });
            this.canvas.add(text);
            this.canvas.setActiveObject(text);
            text.enterEditing();
            this.isDrawing = false;
            this.saveState();
            this.emitSync('add-object', { object: this.serializeObject(text), page: this.currentPage });
        } else if (this.currentTool === 'eraser') {
            if (e.target) {
                const targetObj = e.target;
                const serialized = this.serializeObject(targetObj);
                this.canvas.remove(targetObj);
                this.saveState();
                this.emitSync('remove-object', { object: serialized, page: this.currentPage });
            }
            this.isDrawing = false;
        }
    }

    handleMouseMove(e) {
        if (!this.isDrawing || !this.activeShape) return;
        const pointer = this.canvas.getPointer(e.e);

        if (this.currentTool === 'rect') {
            const width = Math.abs(pointer.x - this.origX);
            const height = Math.abs(pointer.y - this.origY);
            if (this.origX > pointer.x) this.activeShape.set({ left: pointer.x });
            if (this.origY > pointer.y) this.activeShape.set({ top: pointer.y });
            this.activeShape.set({ width: width, height: height });
        } else if (this.currentTool === 'circle') {
            const rx = Math.abs(pointer.x - this.origX) / 2;
            const ry = Math.abs(pointer.y - this.origY) / 2;
            if (this.origX > pointer.x) this.activeShape.set({ left: pointer.x });
            if (this.origY > pointer.y) this.activeShape.set({ top: pointer.y });
            this.activeShape.set({ rx: rx, ry: ry });
        } else if (this.currentTool === 'line') {
            this.activeShape.set({ x2: pointer.x, y2: pointer.y });
        }

        this.canvas.renderAll();
    }

    handleMouseUp() {
        if (this.isDrawing && this.activeShape) {
            this.activeShape.setCoords();
            this.saveState();
            this.emitSync('add-object', { object: this.serializeObject(this.activeShape), page: this.currentPage });
        }
        this.isDrawing = false;
        this.activeShape = null;
    }

    clearCanvas(broadcast = true) {
        if (!this.canvas) return;
        this.canvas.clear();
        this.canvas.backgroundColor = '#ffffff';
        this.pdfDoc = null;
        this.currentPdfUrl = null;
        this.currentPage = 1;
        this.totalPages = 1;
        if (this.onPageChange) {
            this.onPageChange(this.currentPage, this.totalPages, false);
        }
        this.canvas.renderAll();
        this.saveState();
        if (broadcast) {
            this.emitSync('clear', { page: this.currentPage }, false);
        }
    }

    saveState() {
        if (this.isStateChanging || !this.canvas) return;
        const json = JSON.stringify(this.canvas.toJSON(['id', 'name']));
        this.history = this.history.slice(0, this.historyIndex + 1);
        this.history.push(json);
        this.historyIndex++;
    }

    undo() {
        if (this.historyIndex > 0) {
            this.historyIndex--;
            this.isStateChanging = true;
            this.canvas.loadFromJSON(this.history[this.historyIndex], () => {
                this.canvas.renderAll();
                this.isStateChanging = false;
                this.emitSync('load-state', { json: this.history[this.historyIndex], page: this.currentPage }, false);
            });
        }
    }

    redo() {
        if (this.historyIndex < this.history.length - 1) {
            this.historyIndex++;
            this.isStateChanging = true;
            this.canvas.loadFromJSON(this.history[this.historyIndex], () => {
                this.canvas.renderAll();
                this.isStateChanging = false;
                this.emitSync('load-state', { json: this.history[this.historyIndex], page: this.currentPage }, false);
            });
        }
    }

    insertMathFormula(latexStr) {
        if (!window.katex) return;
        try {
            const container = document.createElement('div');
            container.style.position = 'absolute';
            container.style.left = '-9999px';
            document.body.appendChild(container);

            window.katex.render(latexStr, container, {
                displayMode: true,
                throwOnError: false,
            });

            const textContent = container.innerText || latexStr;
            document.body.removeChild(container);

            const fb = window.fabric || (typeof fabric !== 'undefined' ? fabric : null);
            if (!fb || !this.canvas) return;

            const mathObj = new fb.IText(textContent, {
                id: this.generateObjectId(),
                left: this.canvas.width / 3,
                top: this.canvas.height / 3,
                fontFamily: 'KaTeX_Main, Times New Roman, serif',
                fontSize: 24,
                fill: this.currentColor,
                backgroundColor: '#f8fafc',
                padding: 8,
            });

            this.canvas.add(mathObj);
            this.canvas.setActiveObject(mathObj);
            this.canvas.renderAll();
            this.saveState();

            this.emitSync('add-object', { object: this.serializeObject(mathObj), page: this.currentPage });
        } catch (err) {
            console.error('KaTeX render error:', err);
        }
    }

    async loadPdf(pdfUrl, broadcast = true, page = 1) {
        if (!window.pdfjsLib) {
            console.warn('PDF.js library not loaded');
            return;
        }

        try {
            this.currentPdfUrl = pdfUrl;
            const loadingTask = window.pdfjsLib.getDocument(pdfUrl);
            this.pdfDoc = await loadingTask.promise;
            this.totalPages = this.pdfDoc.numPages;
            this.currentPage = Math.min(Math.max(1, page), this.totalPages);
            await this.renderPdfPage(this.currentPage, false);

            if (broadcast) {
                this.emitSync('load-pdf', { url: pdfUrl, page: this.currentPage }, false);
            }
        } catch (err) {
            console.error('Failed to load PDF slide:', err);
        }
    }

    async renderPdfPage(pageNumber, broadcast = true) {
        if (!this.pdfDoc || !this.canvas) return;
        const fb = window.fabric || (typeof fabric !== 'undefined' ? fabric : null);
        if (!fb) return;

        const targetPage = Math.min(Math.max(1, pageNumber), this.totalPages);
        this.currentPage = targetPage;

        const page = await this.pdfDoc.getPage(targetPage);
        const viewport = page.getViewport({ scale: 1.5 });

        const offscreenCanvas = document.createElement('canvas');
        offscreenCanvas.width = viewport.width;
        offscreenCanvas.height = viewport.height;
        const ctx = offscreenCanvas.getContext('2d');

        await page.render({ canvasContext: ctx, viewport: viewport }).promise;

        const imgData = offscreenCanvas.toDataURL('image/png');
        fb.Image.fromURL(imgData, (img) => {
            img.scaleToWidth(this.canvas.width);
            this.canvas.setBackgroundImage(img, () => {
                this.canvas.renderAll();
                this.saveState();
                if (broadcast) {
                    this.emitSync('change-page', { page: targetPage, url: this.currentPdfUrl }, false);
                }
            });
        });

        if (this.onPageChange) {
            this.onPageChange(this.currentPage, this.totalPages, true);
        }
    }

    nextPdfPage() {
        if (this.pdfDoc && this.currentPage < this.totalPages) {
            this.renderPdfPage(this.currentPage + 1, true);
        }
    }

    prevPdfPage() {
        if (this.pdfDoc && this.currentPage > 1) {
            this.renderPdfPage(this.currentPage - 1, true);
        }
    }

    handleRemoteAction(action, data) {
        if (!this.canvas) return;
        const fb = window.fabric || (typeof fabric !== 'undefined' ? fabric : null);

        this.isReceivingRemote = true;
        try {
            if (action === 'clear') {
                this.clearCanvas(false);
            } else if (action === 'add-object' && fb && data.object) {
                fb.util.enlivenObjects([data.object], (objects) => {
                    objects.forEach((obj) => {
                        if (data.object.id && !obj.id) {
                            obj.set('id', data.object.id);
                        }
                        const existing = obj.id
                            ? this.canvas.getObjects().find(o => o.id === obj.id)
                            : null;
                        if (!existing) {
                            this.canvas.add(obj);
                        }
                    });
                    this.canvas.renderAll();
                    this.saveState();
                });
            } else if (action === 'modify-object' && data.object) {
                const target = this.canvas.getObjects().find(o =>
                    (data.object.id && o.id === data.object.id)
                    || (o.left === data.object.left && o.top === data.object.top && o.type === data.object.type)
                );
                if (target) {
                    target.set(data.object);
                    target.setCoords();
                    this.canvas.renderAll();
                    this.saveState();
                }
            } else if (action === 'remove-object' && data.object) {
                const target = this.canvas.getObjects().find(o =>
                    (data.object.id && o.id === data.object.id)
                    || (o.left === data.object.left && o.top === data.object.top)
                );
                if (target) {
                    this.canvas.remove(target);
                    this.canvas.renderAll();
                    this.saveState();
                }
            } else if (action === 'load-state' && data.json) {
                this.loadSnapshot(data.json, false);
            } else if (action === 'load-pdf' && data.url) {
                this.loadPdf(data.url, false, data.page || 1);
            } else if (action === 'change-page' && data.page) {
                if (this.pdfDoc) {
                    this.renderPdfPage(data.page, false);
                } else if (data.url) {
                    this.loadPdf(data.url, false, data.page);
                }
            }
        } finally {
            this.isReceivingRemote = false;
        }
    }

    resizeCanvas() {
        const container = document.getElementById('whiteboard-container');
        if (!container || !this.canvas) return;
        this.canvas.setWidth(container.clientWidth);
        this.canvas.setHeight(container.clientHeight);
        this.canvas.renderAll();
    }

    hexToRgba(hex, alpha) {
        let c;
        if (/^#([A-Fa-f0-9]{3}){1,2}$/.test(hex)) {
            c = hex.substring(1).split('');
            if (c.length === 3) c = [c[0], c[0], c[1], c[1], c[2], c[2]];
            c = '0x' + c.join('');
            return `rgba(${[(c >> 16) & 255, (c >> 8) & 255, c & 255].join(',')},${alpha})`;
        }
        return hex;
    }
}
