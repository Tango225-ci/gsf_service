// Configuration Metro d'Expo, avec les illustrations SVG traitées comme des images (affichées par expo-image).
const { getDefaultConfig } = require('expo/metro-config');

const config = getDefaultConfig(__dirname);
config.resolver.assetExts.push('svg');

module.exports = config;
