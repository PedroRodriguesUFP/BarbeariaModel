import gsap from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';
import Swiper from 'swiper';
import { Navigation, Pagination, Autoplay, Keyboard, EffectCoverflow } from 'swiper/modules';
import { createIcons, icons } from 'lucide';

gsap.registerPlugin(ScrollTrigger);

window.gsap = gsap;
window.ScrollTrigger = ScrollTrigger;
window.Lenis = Lenis;
window.Swiper = Swiper;
window.SwiperModules = { Navigation, Pagination, Autoplay, Keyboard, EffectCoverflow };
window.LucideIcons = { createIcons, icons };

