<script setup lang="ts">
import { computed, onMounted, onUnmounted, useTemplateRef, watch } from 'vue';

const props = defineProps<{
    label: string;
    metric: 'cpuPercent' | 'memoryPercent';
    color: string;
    end: number;
    lastReceivedAt: string | null;
    points: Array<{ timestamp: number; cpuPercent: number; memoryPercent: number }>;
}>();

const canvas = useTemplateRef<HTMLCanvasElement>('chart');
const windowSeconds = 60 * 60;
const sampleIntervalSeconds = 30;
const gapSeconds = 45;
const chartStart = computed(() => props.end - windowSeconds);
const missingRanges = computed(() => {
    const ranges: Array<{ start: number; end: number }> = [];
    let previous: number | undefined;

    for (const { timestamp } of props.points) {
        if (previous !== undefined && timestamp - previous > gapSeconds) {
            ranges.push({ start: previous + sampleIntervalSeconds, end: timestamp });
        }
        previous = timestamp;
    }

    if (previous === undefined && props.lastReceivedAt !== null) {
        previous = Date.parse(props.lastReceivedAt) / 1000;
    }
    if (previous !== undefined && props.end - previous > gapSeconds) {
        ranges.push({ start: Math.max(chartStart.value, previous + sampleIntervalSeconds), end: props.end });
    }

    return ranges;
});
const formatTime = new Intl.DateTimeFormat('ja-JP', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});
const formatSampleTime = new Intl.DateTimeFormat('ja-JP', {
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});
const formatPercent = new Intl.NumberFormat('ja-JP', { maximumFractionDigits: 2 });
const isoTime = (timestamp: number) => new Date(timestamp * 1000).toISOString();
const timeLabels = computed(() => [
    chartStart.value,
    props.end - windowSeconds / 2,
    props.end,
].map((timestamp) => {
    const time = new Date(timestamp * 1000);
    return { dateTime: time.toISOString(), displayTime: formatTime.format(time) };
}));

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

    const colors = getComputedStyle(element);
    const left = Number.parseFloat(colors.getPropertyValue('--chart-inset-left'));
    const right = width - Number.parseFloat(colors.getPropertyValue('--chart-inset-right'));
    const top = 10;
    const bottom = height - 10;
    const start = chartStart.value;
    const x = (timestamp: number) => left + (timestamp - start) / windowSeconds * (right - left);
    const y = (value: number) => bottom - value / 100 * (bottom - top);

    context.fillStyle = colors.getPropertyValue('--chart-missing').trim();
    for (const range of missingRanges.value) {
        const leftEdge = x(range.start);
        context.fillRect(leftEdge, top, x(range.end) - leftEdge, bottom - top);
    }

    context.strokeStyle = colors.getPropertyValue('--border').trim();
    context.fillStyle = colors.getPropertyValue('--muted').trim();
    context.font = `11px ${colors.fontFamily}`;
    context.textAlign = 'right';
    context.textBaseline = 'middle';

    for (const value of [0, 25, 50, 75, 100]) {
        context.setLineDash(value === 0 ? [3, 3] : []);
        context.beginPath();
        context.moveTo(left, y(value));
        context.lineTo(right, y(value));
        context.stroke();
        context.fillText(`${value}%`, left - 8, y(value));
    }

    context.setLineDash([]);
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
    for (const point of props.points) {
        const value = point[props.metric];
        const radius = value === 0 ? 3 : 2;
        const positionX = x(point.timestamp);
        const positionY = y(value);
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
watch(() => [props.points, props.end, props.lastReceivedAt, props.metric, props.color], draw);
</script>

<template>
    <figure class="monitoring-chart">
        <figcaption>
            <span>{{ label }}</span>
            <span v-if="missingRanges.length" class="monitoring-chart-missing">未受信</span>
        </figcaption>
        <canvas
            ref="chart" role="img"
            :aria-label="`直近1時間の${label}、${points.length}件の測定値、${missingRanges.length}件の未受信区間`"
        />
        <div class="monitoring-chart-time">
            <time v-for="tick in timeLabels" :key="tick.dateTime" :datetime="tick.dateTime">{{ tick.displayTime }}</time>
        </div>
        <details class="monitoring-chart-data">
            <summary>測定値と未受信区間</summary>
            <table v-if="points.length">
                <caption>{{ label }}の測定値</caption>
                <thead>
                    <tr><th scope="col">受信時刻</th><th scope="col">使用率</th></tr>
                </thead>
                <tbody>
                    <tr v-for="(point, index) in points" :key="index">
                        <td><time :datetime="isoTime(point.timestamp)">{{ formatSampleTime.format(point.timestamp * 1000) }}</time></td>
                        <td>{{ formatPercent.format(point[metric]) }}%</td>
                    </tr>
                </tbody>
            </table>
            <p v-else>この時間帯の測定値はありません。</p>
            <template v-if="missingRanges.length">
                <p>未受信区間</p>
                <ul>
                    <li v-for="range in missingRanges" :key="range.start">
                        <time :datetime="isoTime(range.start)">{{ formatSampleTime.format(range.start * 1000) }}</time>
                        〜
                        <time :datetime="isoTime(range.end)">{{ formatSampleTime.format(range.end * 1000) }}</time>
                    </li>
                </ul>
            </template>
        </details>
    </figure>
</template>
