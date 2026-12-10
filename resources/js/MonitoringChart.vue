<script setup lang="ts">
import { onMounted, onUnmounted, useTemplateRef, watch } from 'vue';

const props = defineProps<{
    label: string;
    metric: 'cpuPercent' | 'memoryPercent';
    color: string;
    end: number;
    points: Array<{ timestamp: number; cpuPercent: number; memoryPercent: number }>;
}>();

const canvas = useTemplateRef<HTMLCanvasElement>('chart');
const windowSeconds = 60 * 60;
const gapSeconds = 45;
const formatTime = new Intl.DateTimeFormat('ja-JP', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

function draw() {
    const element = canvas.value;
    const context = element?.getContext('2d');
    if (!element || !context) return;

    const { width, height } = element.getBoundingClientRect();
    if (width < 80 || height < 40) return;

    const scale = window.devicePixelRatio || 1;
    element.width = Math.round(width * scale);
    element.height = Math.round(height * scale);
    context.setTransform(scale, 0, 0, scale, 0, 0);

    const left = 43;
    const right = width - 18;
    const top = 10;
    const bottom = height - 26;
    const start = props.end - windowSeconds;
    const x = (timestamp: number) => left + (timestamp - start) / windowSeconds * (right - left);
    const y = (value: number) => bottom - value / 100 * (bottom - top);
    const colors = getComputedStyle(element);

    context.strokeStyle = colors.getPropertyValue('--border').trim();
    context.fillStyle = colors.getPropertyValue('--muted').trim();
    context.font = `11px ${colors.fontFamily}`;
    context.textAlign = 'right';
    context.textBaseline = 'middle';

    for (const value of [0, 25, 50, 75, 100]) {
        context.beginPath();
        context.moveTo(left, y(value));
        context.lineTo(right, y(value));
        context.stroke();
        context.fillText(`${value}%`, left - 8, y(value));
    }

    context.textAlign = 'left';
    context.fillText(formatTime.format(start * 1000), left, bottom + 14);
    context.textAlign = 'center';
    context.fillText(formatTime.format((start + windowSeconds / 2) * 1000), (left + right) / 2, bottom + 14);
    context.textAlign = 'right';
    context.fillText(formatTime.format(props.end * 1000), right, bottom + 14);

    context.strokeStyle = props.color;
    context.fillStyle = props.color;
    context.lineWidth = 2;
    context.lineJoin = 'round';
    context.beginPath();
    let previous: number | undefined;

    for (const point of props.points) {
        const positionX = x(point.timestamp);
        const positionY = y(point[props.metric]);

        if (previous === undefined || point.timestamp - previous > gapSeconds) {
            context.moveTo(positionX, positionY);
        } else {
            context.lineTo(positionX, positionY);
        }

        previous = point.timestamp;
    }

    context.stroke();
    context.beginPath();
    const radius = 2;
    for (const point of props.points) {
        const positionX = x(point.timestamp);
        const positionY = y(point[props.metric]);
        context.moveTo(positionX + radius, positionY);
        context.arc(positionX, positionY, radius, 0, 2 * Math.PI);
    }
    context.fill();
}

let resizeObserver: ResizeObserver | undefined;
onMounted(() => {
    draw();
    if (canvas.value) {
        resizeObserver = new ResizeObserver(draw);
        resizeObserver.observe(canvas.value);
    }
});
onUnmounted(() => resizeObserver?.disconnect());
watch(() => [props.points, props.end, props.metric, props.color], draw);
</script>

<template>
    <figure class="monitoring-chart">
        <figcaption>{{ label }}</figcaption>
        <canvas ref="chart" role="img" :aria-label="`直近1時間の${label}、${points.length}件の測定値`" />
    </figure>
</template>
