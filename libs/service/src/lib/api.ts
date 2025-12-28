import axios, {
  AxiosInstance,
  AxiosRequestConfig,
  AxiosResponse,
  InternalAxiosRequestConfig,
  AxiosError,
} from 'axios';
import { Platform } from 'react-native';
import AsyncStorage from '@react-native-async-storage/async-storage';
import {envService} from '@org/shared-env'; 

// 类型定义先导出
export interface RNRequestConfig extends AxiosRequestConfig {
  skipAuth?: boolean;
  retryCount?: number;
  showLoading?: boolean;
}

export interface RNApiResponse<T = any> {
  data: T;
  status: number;
  message?: string;
  success: boolean;
  code?: string | number;
}

export interface RNApiError extends AxiosError {
  response?: AxiosResponse<{
    message?: string;
    code?: string | number;
    errors?: Record<string, string[]>;
    response?: AxiosResponse<unknown,unknown>
  }>;
}

// 主类
export class RNApiClient {
  private static instance: RNApiClient;
  private axiosInstance: AxiosInstance;
  private isRefreshing = false;
  private refreshSubscribers: Array<(token: string) => void> = [];

  private constructor() { 
    this.axiosInstance = axios.create({
      baseURL: envService.get('NX_API_URL')||envService.get('EXPO_PUBLIC_API_URL'),
      timeout: envService.get('NX_API_TIMEOUT')||envService.get('EXPO_PUBLIC_API_TIMEOUT')||300000,
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Platform': Platform.OS,
        'X-App-Version': '1.0.0',
      },
    });

    this.setupInterceptors();
  }

  static getInstance(): RNApiClient {
    if (!RNApiClient.instance) {
      RNApiClient.instance = new RNApiClient();
    }
    return RNApiClient.instance;
  }

  private async getAuthToken(): Promise<string | null> {
    try {
      return await AsyncStorage.getItem('auth_token');
    } catch (error) {
      console.error('Failed to get auth token:', error);
      return null;
    }
  }

  private async refreshToken(): Promise<string | null> {
    try {
      const refreshToken = await AsyncStorage.getItem('refresh_token');
      if (!refreshToken) return null;

      const response = await axios.post('/auth/refresh', {
        refresh_token: refreshToken,
      });

      const { access_token, refresh_token } = response.data;
      
      await AsyncStorage.setItem('auth_token', access_token);
      if (refresh_token) {
        await AsyncStorage.setItem('refresh_token', refresh_token);
      }

      return access_token;
    } catch (error) {
      console.error('Token refresh failed:', error);
      await this.clearAuth();
      return null;
    }
  }

  private async clearAuth(): Promise<void> {
    try {
      await AsyncStorage.multiRemove(['auth_token', 'refresh_token', 'user_info']);
    } catch (error) {
      console.error('Failed to clear auth:', error);
    }
  }

  private setupInterceptors(): void {
    // 请求拦截器
    this.axiosInstance.interceptors.request.use(
      async (config: InternalAxiosRequestConfig) => {
        // 跳过认证的请求
        if (config.headers?.skipAuth) {
          delete config.headers.skipAuth;
          return config;
        }

        // 添加认证 token
        const token = await this.getAuthToken();
        if (token && config.headers) {
          config.headers.Authorization = `Bearer ${token}`;
        }

        // 添加设备信息
        if (config.headers) {
          config.headers['X-Device-Id'] = await this.getDeviceId();
        }

        return config;
      },
      (error: AxiosError) => {
    console.log(error,"err222");
    
        Promise.reject(error)
      }
    );

    // 响应拦截器
    this.axiosInstance.interceptors.response.use(
      (response: AxiosResponse) => {
        // 统一响应格式
        console.log(response.status,'response.status');
        
        const apiResponse: RNApiResponse = {
          data: response.data?.data || response.data,
          status: response.status,
          success: response.data?.success || response.status >= 200 && response.status < 300,
          message: response.data?.message,
          code: response.data?.code,
        };
        
        return {
          ...response,
          data: apiResponse,
        };
      },
      async (error: AxiosError<{message?:string,datas:any,errcode:number}>) => {
        const originalRequest = error.config as InternalAxiosRequestConfig & {
          _retry?: boolean;
        }; 
 
        // 处理 token 过期（401错误）
        if (error.response?.status === 401 && !originalRequest._retry) {
          if (this.isRefreshing) {
            return new Promise((resolve) => {
              this.refreshSubscribers.push((token: string) => {
                originalRequest.headers.Authorization = `Bearer ${token}`;
                resolve(this.axiosInstance(originalRequest));
              });
            });
          }

          originalRequest._retry = true;
          this.isRefreshing = true;

          try {
            const newToken = await this.refreshToken();
            if (newToken) {
              originalRequest.headers.Authorization = `Bearer ${newToken}`;
              
              this.refreshSubscribers.forEach(callback => callback(newToken));
              this.refreshSubscribers = [];
              
              return this.axiosInstance(originalRequest);
            } else {
              await this.clearAuth();
            }
          } catch (refreshError) {
            await this.clearAuth();
          } finally {
            this.isRefreshing = false;
          }
        }

        const errorMessage = this.getErrorMessage(error);

        // console.log('API Error:', errorMessage);

        const apiError: RNApiError = { 
          response: error.response,
          message: errorMessage, 
          code:error.code, 
          isAxiosError:true,
          toJSON:error.toJSON,
          name:error.name
        };

        return Promise.reject(apiError);
      }
    );
  }

  private async getDeviceId(): Promise<string> {
    try {
      let deviceId = await AsyncStorage.getItem('device_id');
      if (!deviceId) {
        deviceId = `device_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`;
        await AsyncStorage.setItem('device_id', deviceId);
      }
      return deviceId;
    } catch {
      return 'unknown_device';
    }
  }

  private getErrorMessage(error: AxiosError<{message?:string,datas:any,errcode:number}>): string {
    if (error.response) {
      const { data, status } = error.response;
      
      if (data?.message) {
        return data.message;
      }

      switch (status) {
        case 400:
          return '请求参数错误';
        case 401:
          return '登录已过期，请重新登录';
        case 403:
          return '没有权限执行此操作';
        case 404:
          return '请求的资源不存在';
        case 422:
          return '数据验证失败';
        case 500:
          return '服务器内部错误';
        case 503:
          return '服务暂时不可用';
        default:
          return `请求失败 (${status})`;
      }
    } else if (error.request) {
      return '网络连接失败，请检查网络设置';
    } else {
      return '请求发送失败';
    }
  }

  // 公共方法
  get client(): AxiosInstance {
    return this.axiosInstance;
  }

  async get<T = any>(url: string, config?: RNRequestConfig): Promise<T> {
    const response = await this.axiosInstance.get<RNApiResponse<T>>(url, config);
    return response.data.data;
  }

  async post<T = any>(url: string, data?: any, config?: RNRequestConfig): Promise<T> {
    const response = await this.axiosInstance.post<RNApiResponse<T>>(url, data, config);
    return response.data.data;
  }

  async put<T = any>(url: string, data?: any, config?: RNRequestConfig): Promise<T> {
    const response = await this.axiosInstance.put<RNApiResponse<T>>(url, data, config);
    return response.data.data;
  }

  async delete<T = any>(url: string, config?: RNRequestConfig): Promise<T> {
    const response = await this.axiosInstance.delete<RNApiResponse<T>>(url, config);
    return response.data.data;
  }

  async patch<T = any>(url: string, data?: any, config?: RNRequestConfig): Promise<T> {
    const response = await this.axiosInstance.patch<RNApiResponse<T>>(url, data, config);
    return response.data.data;
  }

  // 上传文件（React Native 版本）
  async upload<T = any>(
    url: string,
    fileUri: string,
    fileName?: string,
    fileType?: string
  ): Promise<T> {
    const formData = new FormData();
    
    formData.append('file', {
      uri: fileUri,
      type: fileType || 'image/jpeg',
      name: fileName || 'file.jpg',
    } as any);

    return this.post<T>(url, formData, {
      headers: {
        'Content-Type': 'multipart/form-data',
      },
    });
  }

  async setAuth(token: string, refreshToken?: string): Promise<void> {
    try {
      await AsyncStorage.setItem('auth_token', token);
      if (refreshToken) {
        await AsyncStorage.setItem('refresh_token', refreshToken);
      }
      this.axiosInstance.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    } catch (error) {
      console.error('Failed to set auth:', error);
    }
  }

  async clearAuthTokens(): Promise<void> {
    await this.clearAuth();
    delete this.axiosInstance.defaults.headers.common['Authorization'];
  }
}

// 导出便捷方法
export const rnApi = {
  get: <T = any>(url: string, config?: RNRequestConfig): Promise<T> =>
    RNApiClient.getInstance().get<T>(url, config),

  post: <T = any>(url: string, data?: any, config?: RNRequestConfig): Promise<T> =>
    RNApiClient.getInstance().post<T>(url, data, config),

  put: <T = any>(url: string, data?: any, config?: RNRequestConfig): Promise<T> =>
    RNApiClient.getInstance().put<T>(url, data, config),

  delete: <T = any>(url: string, config?: RNRequestConfig): Promise<T> =>
    RNApiClient.getInstance().delete<T>(url, config),

  patch: <T = any>(url: string, data?: any, config?: RNRequestConfig): Promise<T> =>
    RNApiClient.getInstance().patch<T>(url, data, config),

  upload: <T = any>(
    url: string, 
    fileUri: string, 
    fileName?: string, 
    fileType?: string
  ): Promise<T> =>
    RNApiClient.getInstance().upload<T>(url, fileUri, fileName, fileType),

  setAuth: async (token: string, refreshToken?: string): Promise<void> =>
    RNApiClient.getInstance().setAuth(token, refreshToken),

  clearAuth: async (): Promise<void> =>
    RNApiClient.getInstance().clearAuthTokens(),
};

// 默认导出
export default RNApiClient;