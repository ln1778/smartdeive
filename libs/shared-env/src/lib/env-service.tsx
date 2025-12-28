// libs/shared-env/src/lib/env-service.tsx
export class EnvService {
  private static instance: EnvService;
  private env: Record<string,any> = {};

  private constructor() {
    // 收集所有可能的来源
    this.env = {
      ...process.env,
      // 可以添加其他来源
    };
  }

  static getInstance(): EnvService {
    if (!EnvService.instance) {
      EnvService.instance = new EnvService();
    }
    return EnvService.instance;
  }

  get(key: string): any {
    return this.env[key];
  }

  getAll(): Record<string, any> {
    return { ...this.env };
  }

  logEnv() { 
    console.log('NX_API_URL:', this.env.NX_API_URL);
    // 打印其他需要的变量
  }
}

export const envService = EnvService.getInstance();