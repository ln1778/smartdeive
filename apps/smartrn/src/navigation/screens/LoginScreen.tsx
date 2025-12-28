import { Button, Text } from '@react-navigation/elements';
import { Pressable, StyleSheet, View } from 'react-native';
import { useState,useEffect } from 'react';

import {RNApiClient} from "@org/service";

export function LoginScreen() {

 

  const onLogin=()=>{
      console.log("onLogin");
   RNApiClient.getInstance().post("/api/login/login",{username:"lnssh",password:'123456'}).then((res)=>{
  console.log(res,"RNApiClient");
  
    }).catch((err)=>{
  console.log(err,"RNApiClienterr");
    })
  }
  return (
    <View style={styles.container}>
      <Text>Login Screen</Text>
      <Text>Open up 'src/App.tsx' to start working on your app!</Text>
      <Button screen="Profile" params={{ user: 'jane' }}>
        Go to Profile
      </Button>
      <Pressable onPress={onLogin}>
        <Text >Go to Settings</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
    gap: 10,
  },
});
