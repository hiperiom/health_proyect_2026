<script setup lang="ts"></script>

<template>
    <div class="clinic-bg-canvas" aria-hidden="true">
        <svg
            class="clinic-bg-svg"
            viewBox="0 0 1440 900"
            fill="none"
            preserveAspectRatio="xMidYMid slice"
            xmlns="http://www.w3.org/2000/svg"
        >
            <defs>
                <!-- Base atmospheric clinical wash -->
                <linearGradient
                    id="clinicBaseGrad"
                    x1="0"
                    y1="0"
                    x2="1440"
                    y2="900"
                    gradientUnits="userSpaceOnUse"
                >
                    <stop offset="0%" stop-color="var(--clinic-bg-base-start)" />
                    <stop offset="52%" stop-color="var(--clinic-bg-base-mid)" />
                    <stop offset="100%" stop-color="var(--clinic-bg-base-end)" />
                </linearGradient>

                <!-- Soft luminous depth orbs (give frosted glass rich refraction) -->
                <radialGradient
                    id="clinicOrbTeal"
                    cx="0"
                    cy="0"
                    r="1"
                    gradientUnits="userSpaceOnUse"
                    gradientTransform="translate(210 160) rotate(32) scale(560 440)"
                >
                    <stop
                        offset="0%"
                        stop-color="var(--clinic-bg-orb-teal)"
                        stop-opacity="1"
                    />
                    <stop
                        offset="100%"
                        stop-color="var(--clinic-bg-orb-teal)"
                        stop-opacity="0"
                    />
                </radialGradient>

                <radialGradient
                    id="clinicOrbSky"
                    cx="0"
                    cy="0"
                    r="1"
                    gradientUnits="userSpaceOnUse"
                    gradientTransform="translate(1180 180) rotate(-18) scale(540 420)"
                >
                    <stop
                        offset="0%"
                        stop-color="var(--clinic-bg-orb-sky)"
                        stop-opacity="1"
                    />
                    <stop
                        offset="100%"
                        stop-color="var(--clinic-bg-orb-sky)"
                        stop-opacity="0"
                    />
                </radialGradient>

                <radialGradient
                    id="clinicOrbMint"
                    cx="0"
                    cy="0"
                    r="1"
                    gradientUnits="userSpaceOnUse"
                    gradientTransform="translate(860 790) rotate(12) scale(620 380)"
                >
                    <stop
                        offset="0%"
                        stop-color="var(--clinic-bg-orb-mint)"
                        stop-opacity="1"
                    />
                    <stop
                        offset="100%"
                        stop-color="var(--clinic-bg-orb-mint)"
                        stop-opacity="0"
                    />
                </radialGradient>

                <!-- Clinical millimeter dot-grid pattern -->
                <pattern
                    id="clinicDotGrid"
                    width="32"
                    height="32"
                    patternUnits="userSpaceOnUse"
                >
                    <circle
                        cx="1.5"
                        cy="1.5"
                        r="1"
                        fill="var(--clinic-bg-line)"
                    />
                </pattern>

                <!-- Smooth edge fade for the ECG pulse line -->
                <linearGradient
                    id="clinicEcgStroke"
                    x1="120"
                    y1="0"
                    x2="1420"
                    y2="0"
                    gradientUnits="userSpaceOnUse"
                >
                    <stop
                        offset="0%"
                        stop-color="var(--clinic-bg-accent)"
                        stop-opacity="0"
                    />
                    <stop
                        offset="22%"
                        stop-color="var(--clinic-bg-accent)"
                        stop-opacity="0.7"
                    />
                    <stop
                        offset="58%"
                        stop-color="var(--clinic-bg-accent)"
                        stop-opacity="1"
                    />
                    <stop
                        offset="85%"
                        stop-color="var(--clinic-bg-accent)"
                        stop-opacity="0.55"
                    />
                    <stop
                        offset="100%"
                        stop-color="var(--clinic-bg-accent)"
                        stop-opacity="0"
                    />
                </linearGradient>

                <linearGradient
                    id="clinicEcgFill"
                    x1="0"
                    y1="560"
                    x2="0"
                    y2="820"
                    gradientUnits="userSpaceOnUse"
                >
                    <stop
                        offset="0%"
                        stop-color="var(--clinic-bg-accent)"
                        stop-opacity="0.22"
                    />
                    <stop
                        offset="100%"
                        stop-color="var(--clinic-bg-accent)"
                        stop-opacity="0"
                    />
                </linearGradient>
            </defs>

            <!-- Layer 1: Atmospheric clinical gradient & soft depth washes -->
            <rect width="1440" height="900" fill="url(#clinicBaseGrad)" />
            <rect width="1440" height="900" fill="url(#clinicOrbTeal)" />
            <rect width="1440" height="900" fill="url(#clinicOrbSky)" />
            <rect width="1440" height="900" fill="url(#clinicOrbMint)" />

            <!-- Layer 2: Subtle millimeter clinical grid -->
            <rect
                width="1440"
                height="900"
                fill="url(#clinicDotGrid)"
                opacity="var(--clinic-bg-grid-opacity)"
            />

            <!-- Layer 3: Upper-right architectural medical cross & vital pulse rings -->
            <g
                transform="translate(1165, 195)"
                opacity="var(--clinic-bg-motif-opacity)"
            >
                <circle
                    cx="0"
                    cy="0"
                    r="168"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1"
                    stroke-dasharray="4 8"
                />
                <circle
                    cx="0"
                    cy="0"
                    r="116"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <circle
                    cx="0"
                    cy="0"
                    r="66"
                    fill="var(--clinic-bg-accent)"
                    fill-opacity="0.14"
                />
                <!-- Geometric medical cross -->
                <path
                    d="M-14 -44H14V-14H44V14H14V44H-14V14H-44V-14H-14V-44Z"
                    fill="var(--clinic-bg-accent)"
                    fill-opacity="0.26"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.5"
                    stroke-linejoin="round"
                />
                <!-- Cardinal precision ticks -->
                <line
                    x1="0"
                    y1="-186"
                    x2="0"
                    y2="-152"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                    stroke-linecap="round"
                />
                <line
                    x1="0"
                    y1="152"
                    x2="0"
                    y2="186"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                    stroke-linecap="round"
                />
                <line
                    x1="-186"
                    y1="0"
                    x2="-152"
                    y2="0"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                    stroke-linecap="round"
                />
                <line
                    x1="152"
                    y1="0"
                    x2="186"
                    y2="0"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                    stroke-linecap="round"
                />
            </g>

            <!-- Layer 4: Lower-left molecular / biomedical diagnostic constellation -->
            <g
                transform="translate(190, 710)"
                opacity="var(--clinic-bg-motif-opacity)"
            >
                <line
                    x1="-70"
                    y1="30"
                    x2="20"
                    y2="-35"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <line
                    x1="20"
                    y1="-35"
                    x2="115"
                    y2="15"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <line
                    x1="20"
                    y1="-35"
                    x2="45"
                    y2="-125"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <line
                    x1="-70"
                    y1="30"
                    x2="18"
                    y2="86"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <circle
                    cx="-70"
                    cy="30"
                    r="22"
                    fill="var(--clinic-bg-accent)"
                    fill-opacity="0.16"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <circle
                    cx="20"
                    cy="-35"
                    r="30"
                    fill="var(--clinic-bg-accent)"
                    fill-opacity="0.12"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <circle
                    cx="20"
                    cy="-35"
                    r="9"
                    fill="var(--clinic-bg-accent)"
                    fill-opacity="0.35"
                />
                <circle
                    cx="115"
                    cy="15"
                    r="16"
                    fill="var(--clinic-bg-accent)"
                    fill-opacity="0.14"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <circle
                    cx="45"
                    cy="-125"
                    r="12"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
                <circle
                    cx="18"
                    cy="86"
                    r="14"
                    stroke="var(--clinic-bg-accent)"
                    stroke-width="1.25"
                />
            </g>

            <!-- Layer 5: Minimalist clinical ECG / cardiac waveform across the lower horizon -->
            <g opacity="var(--clinic-bg-ecg-opacity)">
                <path
                    d="M120 715 H420 C435 715 442 701 452 701 C462 701 469 715 484 715 H522 L538 732 L560 612 L582 764 L598 715 H646 C666 715 676 686 694 686 C712 686 724 715 746 715 H940 C954 715 961 703 970 703 C979 703 986 715 1000 715 H1034 L1048 730 L1068 628 L1088 756 L1102 715 H1148 C1166 715 1176 690 1192 690 C1208 690 1218 715 1238 715 H1420 V820 H120 Z"
                    fill="url(#clinicEcgFill)"
                />
                <path
                    d="M120 715 H420 C435 715 442 701 452 701 C462 701 469 715 484 715 H522 L538 732 L560 612 L582 764 L598 715 H646 C666 715 676 686 694 686 C712 686 724 715 746 715 H940 C954 715 961 703 970 703 C979 703 986 715 1000 715 H1034 L1048 730 L1068 628 L1088 756 L1102 715 H1148 C1166 715 1176 690 1192 690 C1208 690 1218 715 1238 715 H1420"
                    stroke="url(#clinicEcgStroke)"
                    stroke-width="1.75"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </g>
        </svg>
    </div>
</template>
