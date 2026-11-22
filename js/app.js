document.addEventListener('DOMContentLoaded', () => {
    const root = document.documentElement;
    const savedTheme = localStorage.getItem('uthm-theme');
    if (savedTheme) root.dataset.theme = savedTheme;

    document.getElementById('themeToggle')?.addEventListener('click', () => {
        root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        localStorage.setItem('uthm-theme', root.dataset.theme);
    });

    document.getElementById('sidebarToggle')?.addEventListener('click', () => {
        document.getElementById('sidebar')?.classList.toggle('open');
    });

    const sidebarGroups = [...document.querySelectorAll('.nav-group')];
    sidebarGroups.forEach((group) => {
        group.addEventListener('toggle', () => {
            if (!group.open) return;
            sidebarGroups.forEach((otherGroup) => {
                if (otherGroup !== group && otherGroup.open) otherGroup.open = false;
            });
        });
    });

    document.querySelectorAll('[data-counter]').forEach((node) => {
        const target = Number(node.dataset.counter || 0);
        let current = 0;
        const step = Math.max(1, Math.ceil(target / 32));
        const timer = setInterval(() => {
            current += step;
            if (current >= target) {
                current = target;
                clearInterval(timer);
            }
            node.textContent = current.toLocaleString();
        }, 24);
    });

    const parseData = (canvas, key) => JSON.parse(canvas?.dataset[key] || '[]');
    const chartLineColor = '#91363c';
    const chartGreen = '#15803d';
    const chartAmber = '#ff8c00';
    const chartRed = '#ff0000';
    const chartNeutral = '#8a8178';

    if (!window.Chart) {
        const renderLocalCharts = () => drawLocalCharts(parseData, { chartLineColor, chartGreen, chartAmber, chartRed, chartNeutral });
        renderLocalCharts();
        let resizeTimer;
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(renderLocalCharts, 120);
        });
        return;
    }

    Chart.defaults.font.family = 'DM Sans, Arial, sans-serif';
    Chart.defaults.color = '#3e2b2b';

    const gpaTrend = document.getElementById('gpaTrendChart');
    if (gpaTrend) {
        new Chart(gpaTrend, {
            type: 'line',
            data: {
                labels: parseData(gpaTrend, 'labels').map((label) => `Semester ${label}`),
                datasets: [{
                    label: 'Average GPA',
                    data: parseData(gpaTrend, 'values'),
                    borderColor: chartLineColor,
                    backgroundColor: 'rgba(145, 54, 60, .11)',
                    fill: true,
                    tension: .28,
                    borderWidth: 3,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#f8f5ee',
                    pointBorderColor: chartLineColor,
                    pointBorderWidth: 2,
                    pointHitRadius: 12,
                }],
            },
            options: chartOptions('GPA'),
        });
    }

    const studentTrend = document.getElementById('studentGpaChart') || document.getElementById('studentCgpaChart');
    if (studentTrend) {
        new Chart(studentTrend, {
            type: 'line',
            data: {
                labels: parseData(studentTrend, 'labels'),
                datasets: [{
                    label: `Student ${studentTrend.dataset.metric || 'GPA'}`,
                    data: parseData(studentTrend, 'values'),
                    borderColor: chartGreen,
                    backgroundColor: 'rgba(16, 185, 129, .14)',
                    fill: true,
                    tension: .38,
                    borderWidth: 3,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: chartGreen,
                    pointBorderWidth: 3,
                }],
            },
            options: chartOptions(studentTrend.dataset.metric || 'GPA'),
        });
    }

    const riskDistribution = document.getElementById('riskDistributionChart');
    if (riskDistribution) {
        new Chart(riskDistribution, {
            type: 'doughnut',
            data: {
                labels: ['Low Risk', 'Medium Risk', 'High Risk', 'Inconclusive'],
                datasets: [{
                    data: parseData(riskDistribution, 'values'),
                    backgroundColor: [chartGreen, chartAmber, chartRed, chartNeutral],
                    borderColor: '#f8f5ee',
                    borderWidth: 3,
                    hoverOffset: 5,
                    spacing: 3,
                }],
            },
            options: {
                cutout: '62%',
                layout: { padding: 8 },
                plugins: {
                    legend: { position: 'bottom', labels: { color: '#3e2b2b', usePointStyle: true, pointStyle: 'circle', padding: 16, boxWidth: 9, font: { family: 'DM Sans', size: 11, weight: '600' } } },
                    tooltip: tooltipOptions(),
                },
            },
        });
    }

    const failureChart = document.getElementById('failureChart');
    if (failureChart) {
        const failureValues = parseData(failureChart, 'values').map(Number);
        new Chart(failureChart, {
            type: 'bar',
            data: {
                labels: parseData(failureChart, 'labels').map((label) => `Semester ${label}`),
                datasets: [{
                    label: 'Failed Courses',
                    data: failureValues,
                    backgroundColor: '#91363c',
                    borderColor: '#742b33',
                    borderWidth: 1,
                    borderRadius: 4,
                    barPercentage: .62,
                    categoryPercentage: .68,
                }],
            },
            options: countChartOptions(failureValues),
        });
    }

    const variabilityChart = document.getElementById('variabilityChart');
    if (variabilityChart) {
        const variabilityValues = parseData(variabilityChart, 'values').map(Number);
        const variabilityMax = variabilityAxisMax(variabilityValues);
        const variabilityOptions = chartOptions('Coefficient of variation');
        variabilityOptions.scales.y.max = variabilityMax;
        variabilityOptions.scales.y.ticks.callback = (value) => `${Number(value).toFixed(0)}%`;
        new Chart(variabilityChart, {
            type: 'line',
            data: {
                labels: parseData(variabilityChart, 'labels').map((label) => `Semester ${label}`),
                datasets: [{
                    label: 'GPA coefficient of variation',
                    data: variabilityValues,
                    borderColor: '#a75c3b',
                    backgroundColor: 'rgba(167, 92, 59, .10)',
                    fill: true,
                    tension: .2,
                    borderWidth: 3,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    pointBackgroundColor: '#faf3e8',
                    pointBorderColor: '#a75c3b',
                    pointBorderWidth: 2,
                }],
            },
            options: variabilityOptions,
        });
    }

    const reportFailureChart = document.getElementById('failureBySemesterChart');
    if (reportFailureChart) {
        new Chart(reportFailureChart, {
            type: 'bar',
            data: {
                labels: parseData(reportFailureChart, 'labels'),
                datasets: [{
                    label: 'Failed Courses',
                    data: parseData(reportFailureChart, 'values'),
                    backgroundColor: 'rgba(145, 54, 60, .82)',
                    borderColor: '#742b33',
                    borderWidth: 1,
                    borderRadius: 4,
                    barPercentage: .58,
                    categoryPercentage: .72,
                }],
            },
            options: countChartOptions(parseData(reportFailureChart, 'values').map(Number)),
        });
    }

    const programmeChart = document.getElementById('programmeGpaChart');
    if (programmeChart) {
        new Chart(programmeChart, {
            type: 'bar',
            data: {
                labels: parseData(programmeChart, 'labels'),
                datasets: [{
                    label: 'Average latest GPA',
                    data: parseData(programmeChart, 'values'),
                    backgroundColor: 'rgba(145, 54, 60, .82)',
                    borderColor: '#742b33',
                    borderWidth: 1,
                    borderRadius: 4,
                    barPercentage: .62,
                    categoryPercentage: .76,
                }],
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false }, tooltip: tooltipOptions() },
                scales: {
                    x: { beginAtZero: true, max: 4, grid: { color: 'rgba(62,43,43,.12)' }, title: { display: true, text: 'Average GPA / 4.00' } },
                    y: { grid: { display: false } },
                },
            },
        });
    }
});

function chartOptions(title) {
    return {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { intersect: false, mode: 'index' },
        layout: { padding: { top: 8, right: 12, bottom: 4, left: 4 } },
        plugins: {
            legend: {
                display: false,
                align: 'start',
                labels: {
                    usePointStyle: true,
                    pointStyle: 'circle',
                    padding: 18,
                    boxWidth: 8,
                    boxHeight: 8,
                    font: { size: 12, weight: '600' },
                },
            },
            tooltip: tooltipOptions(),
        },
        scales: {
            y: {
                beginAtZero: true,
                max: ['GPA', 'CGPA'].includes(title) ? 4 : undefined,
                title: { display: false, text: title },
                grid: { color: 'rgba(62, 43, 43, .12)', drawBorder: false },
                ticks: { padding: 10, stepSize: title === 'GPA' ? 1 : undefined, font: { size: 11 } },
            },
            x: {
                title: { display: false, text: 'Semester' },
                grid: { display: false },
                ticks: { padding: 8, font: { size: 11 } },
            },
        },
    };
}

function countChartOptions(values) {
    const observedMax = Math.max(0, ...values);
    const stepSize = Math.max(1, Math.ceil(observedMax / 4));
    const max = Math.max(1, Math.ceil(observedMax / stepSize) * stepSize);
    const options = chartOptions('Failures');
    options.scales.y.max = max;
    options.scales.y.ticks.stepSize = stepSize;
    options.scales.y.ticks.precision = 0;
    return options;
}

function variabilityAxisMax(values) {
    const observedMax = Math.max(0, ...values);
    return Math.max(25, Math.ceil(observedMax / 25) * 25);
}

function tooltipOptions() {
    return {
        backgroundColor: '#213d4c',
        padding: 10,
        cornerRadius: 4,
        titleColor: '#f8f5ee',
        bodyColor: '#e6e1d7',
        borderColor: 'rgba(255,255,255,.16)',
        borderWidth: 1,
        displayColors: true,
    };
}

function drawLocalCharts(parseData, colors) {
    document.querySelectorAll('canvas').forEach((canvas) => {
        const labels = parseData(canvas, 'labels');
        const values = parseData(canvas, 'values').map(Number);

        if (canvas.id === 'riskDistributionChart') {
            drawDonut(canvas, values, [colors.chartGreen, colors.chartAmber, colors.chartRed, colors.chartNeutral]);
            return;
        }

        if (canvas.id === 'programmeGpaChart') {
            drawHorizontalBars(canvas, labels, values, colors.chartLineColor);
            return;
        }

        if (canvas.id === 'variabilityChart') {
            drawVariabilityLine(canvas, labels, values, '#a75c3b');
            return;
        }

        if (canvas.id === 'failureChart' || canvas.id === 'failureBySemesterChart') {
            drawBars(canvas, labels, values, '#91363c');
            return;
        }

        drawLine(canvas, labels, values, (canvas.id === 'studentGpaChart' || canvas.id === 'studentCgpaChart') ? colors.chartGreen : colors.chartLineColor);
    });
}

function setupCanvas(canvas) {
    const shell = canvas.parentElement;
    const shellStyle = window.getComputedStyle(shell);
    const horizontalPadding = parseFloat(shellStyle.paddingLeft || 0) + parseFloat(shellStyle.paddingRight || 0);
    const width = Math.max((shell.clientWidth || 640) - horizontalPadding, 240);
    const height = Number(canvas.getAttribute('height')) || 190;
    const ratio = window.devicePixelRatio || 1;
    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    canvas.style.display = 'block';
    canvas.style.width = '100%';
    canvas.style.height = `${height}px`;
    const ctx = canvas.getContext('2d');
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.clearRect(0, 0, width, height);
    ctx.font = '12px "DM Sans", Arial, sans-serif';
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    return { ctx, width, height };
}

function drawLine(canvas, labels, values, color) {
    if (!values.length) return;
    const { ctx, width, height } = setupCanvas(canvas);
    const pad = 46;
    const top = 26;
    const chartBottom = height - pad;
    const max = Math.max(4, ...values);
    const min = 0;
    const points = values.map((value, index) => {
        const x = pad + (index * (width - pad * 2)) / Math.max(values.length - 1, 1);
        const y = chartBottom - ((value - min) / (max - min)) * (height - pad - top);
        return { x, y, value, label: labels[index] };
    });

    drawChartFrame(ctx, width, height, pad, top, chartBottom, max, canvas.id === 'studentCgpaChart' ? 'CGPA' : 'GPA');

    const gradient = ctx.createLinearGradient(0, top, 0, chartBottom);
    gradient.addColorStop(0, 'rgba(145, 54, 60, .14)');
    gradient.addColorStop(1, 'rgba(145, 54, 60, .015)');
    ctx.beginPath();
    points.forEach((point, index) => index ? ctx.lineTo(point.x, point.y) : ctx.moveTo(point.x, point.y));
    ctx.lineTo(points[points.length - 1].x, chartBottom);
    ctx.lineTo(points[0].x, chartBottom);
    ctx.closePath();
    ctx.fillStyle = gradient;
    ctx.fill();

    ctx.beginPath();
    points.forEach((point, index) => index ? ctx.lineTo(point.x, point.y) : ctx.moveTo(point.x, point.y));
    ctx.strokeStyle = color;
    ctx.lineWidth = 3;
    ctx.stroke();

    points.forEach((point) => {
        ctx.beginPath();
        ctx.arc(point.x, point.y, 5, 0, Math.PI * 2);
        ctx.fillStyle = '#f8f5ee';
        ctx.fill();
        ctx.strokeStyle = color;
        ctx.lineWidth = 3;
        ctx.stroke();
        ctx.fillStyle = '#786666';
        ctx.textAlign = 'center';
        ctx.font = '11px "DM Sans", Arial, sans-serif';
        const prefix = canvas.dataset.labelPrefix === undefined ? 'S' : canvas.dataset.labelPrefix;
        ctx.fillText(`${prefix}${point.label}`, point.x, chartBottom + 20);
        ctx.textAlign = 'start';
    });

    drawLegend(ctx, pad, 14, color, canvas.id === 'studentCgpaChart' ? 'Student CGPA' : (canvas.id === 'studentGpaChart' ? 'Student GPA' : 'Average GPA'));
}

function drawChartFrame(ctx, width, height, pad, top, bottom, max, label) {
    ctx.strokeStyle = 'rgba(62,43,43,.12)';
    ctx.lineWidth = 1;
    ctx.fillStyle = '#786666';
    ctx.font = '11px "DM Sans", Arial, sans-serif';
    for (let i = 0; i <= 4; i++) {
        const y = bottom - i * ((bottom - top) / 4);
        ctx.beginPath();
        ctx.moveTo(pad, y);
        ctx.lineTo(width - 22, y);
        ctx.stroke();
        ctx.fillText(String(((max / 4) * i).toFixed(max <= 4 ? 1 : 0)), 8, y + 4);
    }
    ctx.fillStyle = '#786666';
    ctx.font = '600 11px "DM Sans", Arial, sans-serif';
    ctx.fillText(label, 8, top - 8);
    ctx.fillText('Semester', width - 78, height - 8);
}

function drawBars(canvas, labels, values, color) {
    if (!values.length) return;
    const { ctx, width, height } = setupCanvas(canvas);
    const left = 48;
    const right = 18;
    const top = 24;
    const bottom = height - 42;
    const observedMax = Math.max(0, ...values);
    const stepSize = Math.max(1, Math.ceil(observedMax / 4));
    const max = Math.max(1, Math.ceil(observedMax / stepSize) * stepSize);
    const tickCount = Math.ceil(max / stepSize);
    const plotWidth = width - left - right;
    const plotHeight = bottom - top;
    const slot = plotWidth / values.length;
    const barWidth = Math.min(slot * .58, 58);

    ctx.font = '11px "DM Sans", Arial, sans-serif';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    for (let tick = 0; tick <= tickCount; tick++) {
        const value = tick * stepSize;
        const y = bottom - (value / max) * plotHeight;
        ctx.strokeStyle = value === 0 ? 'rgba(62,43,43,.28)' : 'rgba(62,43,43,.10)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(left, y);
        ctx.lineTo(width - right, y);
        ctx.stroke();
        ctx.fillStyle = '#786666';
        ctx.fillText(String(value), left - 9, y);
    }

    values.forEach((value, index) => {
        const centerX = left + index * slot + slot / 2;
        const x = centerX - barWidth / 2;
        const h = (plotHeight * value) / max;
        const y = bottom - h;
        ctx.fillStyle = color;
        if (h > 0) {
            roundRect(ctx, x, y, barWidth, h, 4);
            ctx.fill();
        }
        ctx.fillStyle = '#786666';
        ctx.textAlign = 'center';
        ctx.font = '11px "DM Sans", Arial, sans-serif';
        ctx.fillText(String(Math.round(value)), centerX, Math.max(top + 10, y - 9));
        const prefix = canvas.dataset.labelPrefix === undefined ? 'S' : canvas.dataset.labelPrefix;
        ctx.fillText(`${prefix}${labels[index]}`, centerX, bottom + 22, Math.max(slot - 4, 34));
    });
    ctx.textBaseline = 'alphabetic';
    ctx.textAlign = 'start';
}

function drawVariabilityLine(canvas, labels, values, color) {
    if (!values.length) return;
    const { ctx, width, height } = setupCanvas(canvas);
    const left = 56;
    const right = 20;
    const top = 22;
    const bottom = height - 42;
    const max = variabilityAxisMax(values);
    const plotWidth = width - left - right;
    const plotHeight = bottom - top;
    const points = values.map((value, index) => ({
        x: values.length === 1 ? left + plotWidth / 2 : left + (index * plotWidth) / (values.length - 1),
        y: bottom - (value / max) * plotHeight,
        value,
        label: labels[index],
    }));

    ctx.font = '11px "DM Sans", Arial, sans-serif';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';
    for (let tick = 0; tick <= 4; tick++) {
        const value = (max * tick) / 4;
        const y = bottom - (value / max) * plotHeight;
        ctx.strokeStyle = tick === 0 ? 'rgba(62,43,43,.28)' : 'rgba(62,43,43,.10)';
        ctx.beginPath();
        ctx.moveTo(left, y);
        ctx.lineTo(width - right, y);
        ctx.stroke();
        ctx.fillStyle = '#786666';
        ctx.fillText(`${value.toFixed(0)}%`, left - 9, y);
    }

    if (points.length > 1) {
        ctx.beginPath();
        points.forEach((point, index) => index === 0 ? ctx.moveTo(point.x, point.y) : ctx.lineTo(point.x, point.y));
        ctx.lineTo(points[points.length - 1].x, bottom);
        ctx.lineTo(points[0].x, bottom);
        ctx.closePath();
        ctx.fillStyle = 'rgba(167, 92, 59, .09)';
        ctx.fill();
    }
    ctx.beginPath();
    points.forEach((point, index) => index === 0 ? ctx.moveTo(point.x, point.y) : ctx.lineTo(point.x, point.y));
    ctx.strokeStyle = color;
    ctx.lineWidth = 3;
    ctx.stroke();

    points.forEach((point) => {
        ctx.beginPath();
        ctx.arc(point.x, point.y, 5, 0, Math.PI * 2);
        ctx.fillStyle = '#faf3e8';
        ctx.fill();
        ctx.strokeStyle = color;
        ctx.lineWidth = 2.5;
        ctx.stroke();
        ctx.fillStyle = '#594446';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'alphabetic';
        ctx.font = '600 11px "DM Sans", Arial, sans-serif';
        ctx.fillText(`${Number(point.value).toFixed(1)}%`, point.x, Math.max(top + 11, point.y - 11));
        const prefix = canvas.dataset.labelPrefix === undefined ? 'S' : canvas.dataset.labelPrefix;
        ctx.fillStyle = '#786666';
        ctx.font = '11px "DM Sans", Arial, sans-serif';
        ctx.fillText(`${prefix}${point.label}`, point.x, bottom + 22, Math.max(plotWidth / values.length - 4, 38));
    });
    ctx.textAlign = 'start';
    ctx.textBaseline = 'alphabetic';
}

function drawHorizontalBars(canvas, labels, values, color) {
    if (!values.length) return;
    const { ctx, width, height } = setupCanvas(canvas);
    const left = Math.min(205, Math.max(112, width * .38));
    const right = 36;
    const top = 12;
    const bottom = height - 14;
    const rowHeight = (bottom - top) / values.length;
    const barWidth = width - left - right;
    const max = 4;
    ctx.font = '11px "DM Sans", Arial, sans-serif';
    values.forEach((value, index) => {
        const y = top + index * rowHeight;
        const label = String(labels[index] ?? '');
        const shortLabel = label.length > 26 ? `${label.slice(0, 23)}…` : label;
        ctx.fillStyle = '#786666';
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';
        ctx.fillText(shortLabel, left - 9, y + rowHeight / 2, left - 16);
        ctx.textAlign = 'left';
        ctx.fillStyle = 'rgba(62,43,43,.08)';
        roundRect(ctx, left, y + rowHeight * .23, barWidth, rowHeight * .54, 3);
        ctx.fill();
        ctx.fillStyle = color;
        roundRect(ctx, left, y + rowHeight * .23, Math.max(0, barWidth * Math.min(Number(value), max) / max), rowHeight * .54, 3);
        ctx.fill();
        ctx.fillStyle = '#3e2b2b';
        ctx.textAlign = 'left';
        ctx.fillText(Number(value).toFixed(2), left + barWidth * Math.min(Number(value), max) / max + 6, y + rowHeight / 2);
    });
    ctx.textBaseline = 'alphabetic';
    ctx.textAlign = 'start';
}

function drawDonut(canvas, values, colors) {
    const { ctx, width, height } = setupCanvas(canvas);
    const total = values.reduce((sum, value) => sum + value, 0) || 1;
    const cx = width / 2;
    const cy = height / 2 - 12;
    const radius = Math.min(width, height) * .27;
    let start = -Math.PI / 2;

    values.forEach((value, index) => {
        const angle = (value / total) * Math.PI * 2;
        const mid = start + angle / 2;
        ctx.beginPath();
        ctx.arc(cx, cy, radius, start, start + angle);
        ctx.lineWidth = 24;
        ctx.strokeStyle = colors[index];
        ctx.stroke();
        if (value > 0) {
            const labelRadius = radius + 28;
            const labelX = cx + Math.cos(mid) * labelRadius;
            const labelY = cy + Math.sin(mid) * labelRadius;
            ctx.fillStyle = '#786666';
            ctx.font = '600 11px "DM Sans", Arial, sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(`${Math.round((value / total) * 100)}%`, labelX, labelY);
        }
        start += angle;
    });

    ctx.fillStyle = '#3e2b2b';
    ctx.font = '600 24px "DM Sans", Arial, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(String(total), cx, cy + 8);
    ctx.fillStyle = '#786666';
    ctx.font = '11px "DM Sans", Arial, sans-serif';
    ctx.fillText('Students', cx, cy + 25);
    ctx.textAlign = 'start';

    const legends = ['Low', 'Medium', 'High', 'Awaiting'];
    const startX = Math.max(12, (width - 288) / 2);
    legends.forEach((legend, index) => {
        const x = startX + index * 72;
        const y = height - 24;
        ctx.fillStyle = colors[index];
        roundRect(ctx, x, y - 9, 10, 10, 3);
        ctx.fill();
        ctx.fillStyle = '#786666';
        ctx.font = '11px "DM Sans", Arial, sans-serif';
        ctx.fillText(legend, x + 15, y);
    });
}

function formatChartValue(value) {
    return Number.isInteger(value) ? String(value) : value.toFixed(2);
}

function drawLegend(ctx, x, y, color, label) {
    ctx.fillStyle = color;
    roundRect(ctx, x, y - 8, 10, 10, 3);
    ctx.fill();
    ctx.fillStyle = '#475569';
    ctx.font = '12px "DM Sans", Arial, sans-serif';
    ctx.fillText(label, x + 16, y + 1);
}

function roundRect(ctx, x, y, width, height, radius) {
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.lineTo(x + width - radius, y);
    ctx.quadraticCurveTo(x + width, y, x + width, y + radius);
    ctx.lineTo(x + width, y + height);
    ctx.lineTo(x, y + height);
    ctx.lineTo(x, y + radius);
    ctx.quadraticCurveTo(x, y, x + radius, y);
    ctx.closePath();
}
