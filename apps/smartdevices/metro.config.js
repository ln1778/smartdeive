// /Users/ln/project/smartdevice/apps/smartdevices/metro.config.js
const path = require('path');
const { getDefaultConfig } = require('metro-config');

module.exports = (async () => {
  const {
    resolver: { sourceExts, assetExts }
  } = await getDefaultConfig();

  return {
    // 项目根目录
    projectRoot: __dirname,
    
    // 监听文件夹（包含 PNPM 的特殊路径）
    watchFolders: [
      __dirname,
      path.join(__dirname, 'node_modules/.pnpm'),
      path.join(__dirname, '../..'), // 上级目录
    ],
    
    transformer: {
      babelTransformerPath: require.resolve('react-native-svg-transformer'),
      getTransformOptions: async () => ({
        transform: {
          experimentalImportSupport: false,
          inlineRequires: true,
        },
      }),
    },
    
    resolver: {
      // 禁用层级查找，PNPM 需要这个
      disableHierarchicalLookup: true,
      
      // 额外的 node_modules 查找路径（针对 PNPM）
      extraNodeModules: {
        // 解决 react-native 核心模块
        'react-native': path.join(__dirname, 'node_modules/react-native'),
        'react': path.join(__dirname, 'node_modules/react'),
        
        // 资产注册表路径修复
        '@react-native/assets-registry': path.join(
          __dirname, 
          'node_modules/react-native/Libraries/Image/AssetRegistry'
        ),
      },
      
      // 源文件扩展名
      sourceExts: [...sourceExts, 'svg', 'cjs', 'mjs'],
      
      // 资产文件扩展名
      assetExts: [...assetExts.filter(ext => ext !== 'svg'), 'bin'],
      
      // 解决 PNPM 的 node_modules 结构
      nodeModulesPaths: [
        path.resolve(__dirname, 'node_modules'),
        path.resolve(__dirname, 'node_modules/.pnpm'),
        path.resolve(__dirname, '../../node_modules'),
      ],
      
      // 强制包含的模块（解决 missing-asset-registry-path）
      extraResolveFields: ['browser', 'react-native'],
      
      // 解析主要字段顺序
      resolverMainFields: ['react-native', 'browser', 'main'],
    },
    
    server: {
      enhanceMiddleware: (middleware) => {
        return (req, res, next) => {
          // 修复 PNPM 路径请求
          if (req.url.startsWith('/node_modules/.pnpm/')) {
            req.url = req.url.replace('/node_modules/.pnpm/', '/');
          }
          return middleware(req, res, next);
        };
      },
    },
  };
})();