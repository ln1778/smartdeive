// apps/smartrn/src/environments/environment.ts
export const environment :{production?:boolean,apiUrl:string}= {
  production: false,
  apiUrl: process.env['NX_API_URL'] || 'http://localhost:3000'
}; 