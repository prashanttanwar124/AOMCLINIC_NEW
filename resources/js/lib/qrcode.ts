/**
 * Zero-dependency ISO/IEC 18004 QR Code SVG generator (Byte mode, ECC Level M, Versions 1–10).
 * Supports URLs and UTF-8 payloads up to 213 bytes cleanly without external runtime dependencies.
 */

export interface QrSvgModel {
    version: number;
    size: number;
    quietZone: number;
    viewBoxSize: number;
    pathData: string;
}

interface VersionSpec {
    version: number;
    ecCodewordsPerBlock: number;
    groups: ReadonlyArray<readonly [blocks: number, dataCodewords: number]>;
    alignmentCenters: readonly number[];
}

// ISO/IEC 18004 Table 9 (Error Correction Level M, Versions 1–10)
const VERSION_SPECS: readonly VersionSpec[] = [
    { version: 1, ecCodewordsPerBlock: 10, groups: [[1, 16]], alignmentCenters: [] },
    { version: 2, ecCodewordsPerBlock: 16, groups: [[1, 28]], alignmentCenters: [6, 18] },
    { version: 3, ecCodewordsPerBlock: 26, groups: [[1, 44]], alignmentCenters: [6, 22] },
    { version: 4, ecCodewordsPerBlock: 18, groups: [[2, 32]], alignmentCenters: [6, 26] },
    { version: 5, ecCodewordsPerBlock: 24, groups: [[2, 43]], alignmentCenters: [6, 30] },
    { version: 6, ecCodewordsPerBlock: 16, groups: [[4, 27]], alignmentCenters: [6, 34] },
    { version: 7, ecCodewordsPerBlock: 18, groups: [[4, 31]], alignmentCenters: [6, 22, 38] },
    { version: 8, ecCodewordsPerBlock: 22, groups: [[2, 38], [2, 39]], alignmentCenters: [6, 24, 42] },
    { version: 9, ecCodewordsPerBlock: 22, groups: [[3, 36], [2, 37]], alignmentCenters: [6, 26, 46] },
    { version: 10, ecCodewordsPerBlock: 26, groups: [[4, 43], [1, 44]], alignmentCenters: [6, 28, 50] },
];

// GF(256) lookup tables using primitive polynomial 0x11D (x^8 + x^4 + x^3 + x^2 + 1)
const GF_EXP = new Uint8Array(512);
const GF_LOG = new Uint8Array(256);

(function initGaloisTables(): void {
    let value = 1;

    for (let i = 0; i < 255; i++) {
        GF_EXP[i] = value;
        GF_LOG[value] = i;
        value <<= 1;

        if ((value & 0x100) !== 0) {
            value ^= 0x11d;
        }
    }

    for (let i = 255; i < 512; i++) {
        GF_EXP[i] = GF_EXP[i - 255];
    }
})();

function gfMul(a: number, b: number): number {
    if (a === 0 || b === 0) {
        return 0;
    }

    return GF_EXP[GF_LOG[a] + GF_LOG[b]];
}

function rsGeneratorPoly(degree: number): Uint8Array {
    let poly = new Uint8Array([1]);

    for (let i = 0; i < degree; i++) {
        const root = GF_EXP[i];
        const next = new Uint8Array(poly.length + 1);

        for (let j = 0; j < poly.length; j++) {
            next[j] ^= poly[j];
            next[j + 1] ^= gfMul(poly[j], root);
        }

        poly = next;
    }

    return poly;
}

function rsComputeEcc(data: Uint8Array, ecLength: number): Uint8Array {
    const generator = rsGeneratorPoly(ecLength);
    const remainder = new Uint8Array(ecLength);

    for (let i = 0; i < data.length; i++) {
        const factor = data[i] ^ remainder[0];

        for (let j = 0; j < ecLength - 1; j++) {
            remainder[j] = remainder[j + 1];
        }

        remainder[ecLength - 1] = 0;

        for (let j = 0; j < ecLength; j++) {
            remainder[j] ^= gfMul(generator[j + 1], factor);
        }
    }

    return remainder;
}

function totalDataCodewords(spec: VersionSpec): number {
    return spec.groups.reduce((sum, [blocks, cw]) => sum + blocks * cw, 0);
}

function charCountBits(version: number): number {
    return version <= 9 ? 8 : 16;
}

function selectVersion(byteLength: number): VersionSpec {
    for (const spec of VERSION_SPECS) {
        const totalBits = totalDataCodewords(spec) * 8;
        const neededBits = 4 + charCountBits(spec.version) + byteLength * 8;

        if (neededBits <= totalBits) {
            return spec;
        }
    }

    throw new Error(`QR payload (${byteLength} bytes) exceeds Version 10-M capacity.`);
}

function encodeDataCodewords(bytes: Uint8Array, spec: VersionSpec): Uint8Array {
    const capacityCodewords = totalDataCodewords(spec);
    const capacityBits = capacityCodewords * 8;
    const bits: number[] = [];

    const pushBits = (value: number, length: number): void => {
        for (let i = length - 1; i >= 0; i--) {
            bits.push((value >>> i) & 1);
        }
    };

    // Byte mode indicator (0100)
    pushBits(0b0100, 4);
    pushBits(bytes.length, charCountBits(spec.version));

    for (let i = 0; i < bytes.length; i++) {
        pushBits(bytes[i], 8);
    }

    // Terminator (up to 4 zero bits)
    const terminatorLen = Math.min(4, capacityBits - bits.length);

    for (let i = 0; i < terminatorLen; i++) {
        bits.push(0);
    }

    // Pad to next byte boundary
    while (bits.length % 8 !== 0) {
        bits.push(0);
    }

    const codewords = new Uint8Array(capacityCodewords);
    const byteCount = bits.length / 8;

    for (let i = 0; i < byteCount; i++) {
        let byte = 0;

        for (let bit = 0; bit < 8; bit++) {
            byte = (byte << 1) | bits[i * 8 + bit];
        }

        codewords[i] = byte;
    }

    // Pad remaining capacity alternating 0xEC and 0x11
    let padToggle = 0;

    for (let i = byteCount; i < capacityCodewords; i++) {
        codewords[i] = padToggle === 0 ? 0xec : 0x11;
        padToggle ^= 1;
    }

    return codewords;
}

function buildInterleavedCodewords(dataCodewords: Uint8Array, spec: VersionSpec): Uint8Array {
    const dataBlocks: Uint8Array[] = [];
    const ecBlocks: Uint8Array[] = [];

    let offset = 0;
    let maxDataLen = 0;

    for (const [blockCount, dataCwPerBlock] of spec.groups) {
        maxDataLen = Math.max(maxDataLen, dataCwPerBlock);

        for (let b = 0; b < blockCount; b++) {
            const block = dataCodewords.slice(offset, offset + dataCwPerBlock);
            offset += dataCwPerBlock;
            dataBlocks.push(block);
            ecBlocks.push(rsComputeEcc(block, spec.ecCodewordsPerBlock));
        }
    }

    const totalLen = dataCodewords.length + ecBlocks.length * spec.ecCodewordsPerBlock;
    const result = new Uint8Array(totalLen);
    let out = 0;

    for (let i = 0; i < maxDataLen; i++) {
        for (let b = 0; b < dataBlocks.length; b++) {
            if (i < dataBlocks[b].length) {
                result[out++] = dataBlocks[b][i];
            }
        }
    }

    for (let i = 0; i < spec.ecCodewordsPerBlock; i++) {
        for (let b = 0; b < ecBlocks.length; b++) {
            result[out++] = ecBlocks[b][i];
        }
    }

    return result;
}

function createBoolGrid(size: number): boolean[][] {
    return Array.from({ length: size }, () => Array<boolean>(size).fill(false));
}

function setFunctionModule(
    modules: boolean[][],
    isFunction: boolean[][],
    row: number,
    col: number,
    isDark: boolean,
): void {
    modules[row][col] = isDark;
    isFunction[row][col] = true;
}

function drawFinderPattern(
    modules: boolean[][],
    isFunction: boolean[][],
    centerRow: number,
    centerCol: number,
    size: number,
): void {
    for (let dy = -4; dy <= 4; dy++) {
        for (let dx = -4; dx <= 4; dx++) {
            const r = centerRow + dy;
            const c = centerCol + dx;

            if (r < 0 || r >= size || c < 0 || c >= size) {
                continue;
            }

            const dist = Math.max(Math.abs(dx), Math.abs(dy));
            const isDark = dist !== 2 && dist !== 4;
            setFunctionModule(modules, isFunction, r, c, isDark);
        }
    }
}

function drawAlignmentPattern(
    modules: boolean[][],
    isFunction: boolean[][],
    centerRow: number,
    centerCol: number,
): void {
    for (let dy = -2; dy <= 2; dy++) {
        for (let dx = -2; dx <= 2; dx++) {
            const dist = Math.max(Math.abs(dx), Math.abs(dy));
            setFunctionModule(
                modules,
                isFunction,
                centerRow + dy,
                centerCol + dx,
                dist !== 1,
            );
        }
    }
}

function drawFormatBits(
    modules: boolean[][],
    isFunction: boolean[][],
    mask: number,
    size: number,
): void {
    // Error correction level M = 0b00
    const data = (0b00 << 3) | mask;
    let rem = data;

    for (let i = 0; i < 10; i++) {
        rem = (rem << 1) ^ ((rem >>> 9) * 0x537);
    }

    const bits = ((data << 10) | rem) ^ 0x5412;

    const getBit = (index: number): boolean => ((bits >>> index) & 1) !== 0;

    // Copy 1: around top-left finder (bit 14 at (8,0) down to bit 0 at (0,8))
    const copy1Coords: ReadonlyArray<readonly [number, number]> = [
        [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
        [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
    ];

    for (let i = 0; i < 15; i++) {
        const [r, c] = copy1Coords[i];
        setFunctionModule(modules, isFunction, r, c, getBit(14 - i));
    }

    // Copy 2: bottom-left vertical (bits 14..8) + dark module + top-right horizontal (bits 7..0)
    for (let i = 0; i < 7; i++) {
        setFunctionModule(modules, isFunction, size - 1 - i, 8, getBit(14 - i));
    }

    setFunctionModule(modules, isFunction, size - 8, 8, true);

    for (let i = 0; i < 8; i++) {
        setFunctionModule(modules, isFunction, 8, size - 8 + i, getBit(7 - i));
    }
}

function drawVersionBits(
    modules: boolean[][],
    isFunction: boolean[][],
    version: number,
    size: number,
): void {
    if (version < 7) {
        return;
    }

    let rem = version;

    for (let i = 0; i < 12; i++) {
        rem = (rem << 1) ^ ((rem >>> 11) * 0x1f25);
    }

    const bits = (version << 12) | rem;

    for (let i = 0; i < 18; i++) {
        const isDark = ((bits >>> i) & 1) !== 0;
        const a = Math.floor(i / 3);
        const b = size - 11 + (i % 3);
        setFunctionModule(modules, isFunction, b, a, isDark);
        setFunctionModule(modules, isFunction, a, b, isDark);
    }
}

function drawFunctionPatterns(
    modules: boolean[][],
    isFunction: boolean[][],
    spec: VersionSpec,
    size: number,
): void {
    // Timing patterns (row 6 and col 6)
    for (let i = 0; i < size; i++) {
        setFunctionModule(modules, isFunction, 6, i, i % 2 === 0);
        setFunctionModule(modules, isFunction, i, 6, i % 2 === 0);
    }

    // Finder patterns + separators
    drawFinderPattern(modules, isFunction, 3, 3, size);
    drawFinderPattern(modules, isFunction, 3, size - 4, size);
    drawFinderPattern(modules, isFunction, size - 4, 3, size);

    // Alignment patterns
    const centers = spec.alignmentCenters;

    for (let i = 0; i < centers.length; i++) {
        for (let j = 0; j < centers.length; j++) {
            const overlapsFinder =
                (i === 0 && j === 0) ||
                (i === 0 && j === centers.length - 1) ||
                (i === centers.length - 1 && j === 0);

            if (!overlapsFinder) {
                drawAlignmentPattern(modules, isFunction, centers[i], centers[j]);
            }
        }
    }

    // Reserve format & version regions before placing data modules
    drawFormatBits(modules, isFunction, 0, size);
    drawVersionBits(modules, isFunction, spec.version, size);
}

function drawCodewords(
    modules: boolean[][],
    isFunction: boolean[][],
    codewords: Uint8Array,
    size: number,
): void {
    const totalBits = codewords.length * 8;
    let bitIndex = 0;
    let upward = true;

    for (let right = size - 1; right >= 1; right -= 2) {
        if (right === 6) {
            right = 5;
        }

        for (let step = 0; step < size; step++) {
            const r = upward ? size - 1 - step : step;

            for (let dx = 0; dx < 2; dx++) {
                const c = right - dx;

                if (isFunction[r][c]) {
                    continue;
                }

                let isDark = false;

                if (bitIndex < totalBits) {
                    const byte = codewords[bitIndex >>> 3];
                    isDark = ((byte >>> (7 - (bitIndex & 7))) & 1) !== 0;
                }

                modules[r][c] = isDark;
                bitIndex++;
            }
        }

        upward = !upward;
    }
}

function shouldInvertMask(mask: number, r: number, c: number): boolean {
    switch (mask) {
        case 0:
            return (r + c) % 2 === 0;
        case 1:
            return r % 2 === 0;
        case 2:
            return c % 3 === 0;
        case 3:
            return (r + c) % 3 === 0;
        case 4:
            return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
        case 5:
            return ((r * c) % 2) + ((r * c) % 3) === 0;
        case 6:
            return (((r * c) % 2) + ((r * c) % 3)) % 2 === 0;
        case 7:
            return (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
        default:
            return false;
    }
}

function applyMask(
    modules: boolean[][],
    isFunction: boolean[][],
    mask: number,
    size: number,
): void {
    for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
            if (!isFunction[r][c] && shouldInvertMask(mask, r, c)) {
                modules[r][c] = !modules[r][c];
            }
        }
    }
}

function evaluatePenalty(modules: boolean[][], size: number): number {
    let penalty = 0;

    // Rule 1 & Rule 3 along rows and columns
    const scoreLine = (getCell: (index: number) => boolean): void => {
        let runColor = getCell(0);
        let runLength = 1;

        for (let i = 1; i < size; i++) {
            const color = getCell(i);

            if (color === runColor) {
                runLength++;
            } else {
                if (runLength >= 5) {
                    penalty += 3 + (runLength - 5);
                }

                runColor = color;
                runLength = 1;
            }
        }

        if (runLength >= 5) {
            penalty += 3 + (runLength - 5);
        }

        // Finder-like 1:1:3:1:1 with 4 light modules on either side
        for (let i = 0; i <= size - 11; i++) {
            const patternA =
                getCell(i) &&
                !getCell(i + 1) &&
                getCell(i + 2) &&
                getCell(i + 3) &&
                getCell(i + 4) &&
                !getCell(i + 5) &&
                getCell(i + 6) &&
                !getCell(i + 7) &&
                !getCell(i + 8) &&
                !getCell(i + 9) &&
                !getCell(i + 10);

            const patternB =
                !getCell(i) &&
                !getCell(i + 1) &&
                !getCell(i + 2) &&
                !getCell(i + 3) &&
                getCell(i + 4) &&
                !getCell(i + 5) &&
                getCell(i + 6) &&
                getCell(i + 7) &&
                getCell(i + 8) &&
                !getCell(i + 9) &&
                getCell(i + 10);

            if (patternA || patternB) {
                penalty += 40;
            }
        }
    };

    for (let r = 0; r < size; r++) {
        scoreLine((c) => modules[r][c]);
    }

    for (let c = 0; c < size; c++) {
        scoreLine((r) => modules[r][c]);
    }

    // Rule 2: 2x2 same-color blocks
    for (let r = 0; r < size - 1; r++) {
        for (let c = 0; c < size - 1; c++) {
            const color = modules[r][c];

            if (
                color === modules[r][c + 1] &&
                color === modules[r + 1][c] &&
                color === modules[r + 1][c + 1]
            ) {
                penalty += 3;
            }
        }
    }

    // Rule 4: dark module balance around 50%
    let darkCount = 0;

    for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
            if (modules[r][c]) {
                darkCount++;
            }
        }
    }

    const total = size * size;
    const k = Math.floor(Math.abs(darkCount * 20 - total * 10) / total);
    penalty += k * 10;

    return penalty;
}

/**
 * Generate a scannable QR Code boolean matrix (true = dark module) for any UTF-8 string up to 213 bytes.
 */
export function generateQrMatrix(text: string): {
    version: number;
    size: number;
    modules: boolean[][];
} {
    const bytes = new TextEncoder().encode(text);
    const spec = selectVersion(bytes.length);
    const size = 17 + spec.version * 4;

    const dataCodewords = encodeDataCodewords(bytes, spec);
    const allCodewords = buildInterleavedCodewords(dataCodewords, spec);

    const modules = createBoolGrid(size);
    const isFunction = createBoolGrid(size);

    drawFunctionPatterns(modules, isFunction, spec, size);
    drawCodewords(modules, isFunction, allCodewords, size);

    let bestMask = 0;
    let bestPenalty = Number.POSITIVE_INFINITY;

    for (let mask = 0; mask < 8; mask++) {
        applyMask(modules, isFunction, mask, size);
        drawFormatBits(modules, isFunction, mask, size);

        const penalty = evaluatePenalty(modules, size);

        if (penalty < bestPenalty) {
            bestPenalty = penalty;
            bestMask = mask;
        }

        // Undo mask (XOR is self-inverse)
        applyMask(modules, isFunction, mask, size);
    }

    applyMask(modules, isFunction, bestMask, size);
    drawFormatBits(modules, isFunction, bestMask, size);

    return {
        version: spec.version,
        size,
        modules,
    };
}

/**
 * Build a crisp SVG path model (with 4-module quiet zone) ready for inline <svg> rendering.
 */
export function buildQrSvgModel(text: string, quietZone = 4): QrSvgModel {
    const { version, size, modules } = generateQrMatrix(text);
    const parts: string[] = [];

    for (let r = 0; r < size; r++) {
        let c = 0;

        while (c < size) {
            if (!modules[r][c]) {
                c++;
                continue;
            }

            const start = c;

            while (c < size && modules[r][c]) {
                c++;
            }

            const runWidth = c - start;
            parts.push(
                `M${start + quietZone} ${r + quietZone}h${runWidth}v1h-${runWidth}z`,
            );
        }
    }

    return {
        version,
        size,
        quietZone,
        viewBoxSize: size + quietZone * 2,
        pathData: parts.join(''),
    };
}
